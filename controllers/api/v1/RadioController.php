<?php

namespace app\controllers\api\v1;

use app\components\radio\RadioCounts;
use app\models\RadioStation;
use Yii;
use yii\db\Expression;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\HttpException;
use yii\web\Response;
use yii\web\UnauthorizedHttpException;

/**
 * Version 1 of the API of the radio meteor stations (README-radiometeor.md). A change that would break the senders
 * goes in a new version (controllers/api/v2, /api/v2/…), this one keeps working until the stations move. Every request carries the token of a station
 * (`Authorization: Bearer rmt_…` or `X-Api-Token: rmt_…`), and works on that station only:
 *
 * - `GET /api/v1/radio/station`: the station and the last hour it has data for (where to continue the upload);
 * - `GET /api/v1/radio/counts?from=…&to=…`: its hourly counts (ISO 8601 hours, at most a year at a time);
 * - `POST /api/v1/radio/counts`: saves hourly counts, as JSON (`{"counts": [{"hour": "2026-09-01T13:00:00Z",
 *   "count": 253}, …]}`) or as the text of an RMOB .dat file (`Content-Type: text/plain`). Hours already saved get
 *   the new count. Nothing is saved if anything is wrong in the request.
 *
 * The answers are JSON, the errors too (`{"name", "message", "status"}`, plus `errors` for an upload).
 */
class RadioController extends Controller
{
    public $enableCsrfValidation = false;

    /** the largest request body accepted */
    const MAX_BODY = 2 * 1024 * 1024;

    /** @var RadioStation the station of the token */
    private $station;

    public function beforeAction($action)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        // no session, no cookies: the token is the identity
        Yii::$app->user->enableSession = false;

        if (!parent::beforeAction($action)) {
            return false;
        }

        $token = $this->getToken();
        $this->station = $token === null ? null : RadioStation::findByApiToken($token);
        if ($this->station === null) {
            Yii::$app->response->headers->set('WWW-Authenticate', 'Bearer');
            throw new UnauthorizedHttpException('Hiányzó vagy érvénytelen API token.');
        }

        return true;
    }

    /**
     * @return array the station and the span of its data
     */
    public function actionStation()
    {
        $station = $this->station;
        $stats = RadioCounts::getStats([$station->id])[$station->id] ?? null;

        return [
            'id' => $station->id,
            'name' => $station->name,
            'latitude' => (float)$station->latitude,
            'longitude' => (float)$station->longitude,
            'frequency_mhz' => $station->frequency_mhz === null ? null : (float)$station->frequency_mhz,
            'first_hour' => $stats ? $stats['first'] . 'T00:00:00Z' : null,
            'last_hour' => $stats ? str_replace(' ', 'T', $stats['lastHour']) . 'Z' : null,
            'hours' => $stats ? $stats['hours'] : 0,
            'last_upload_at' => $station->last_upload_at === null ? null
                : gmdate('Y-m-d\TH:i:s\Z', strtotime($station->last_upload_at)),
        ];
    }

    /**
     * @param string|null $from first hour (ISO 8601), the default is 7 days ago
     * @param string|null $to last hour (ISO 8601), the default is now
     * @return array ['station_id', 'counts' => [['hour', 'count'], …]]
     * @throws BadRequestHttpException
     */
    public function actionCounts($from = null, $to = null)
    {
        $now = time();
        $fromHour = $from === null ? gmdate('Y-m-d H:00:00', $now - 7 * 86400) : RadioCounts::parseHour((string)$from);
        $toHour = $to === null ? gmdate('Y-m-d H:00:00', $now) : RadioCounts::parseHour((string)$to);
        if ($fromHour === null || $toHour === null) {
            throw new BadRequestHttpException('A "from" és a "to" egész óra legyen ISO 8601 formában, pl. 2026-09-01T00:00:00Z.');
        }
        if (strtotime($toHour . ' UTC') - strtotime($fromHour . ' UTC') > 366 * 86400) {
            throw new BadRequestHttpException('Egyszerre legfeljebb egy évnyi adat kérhető.');
        }

        return [
            'station_id' => $this->station->id,
            'counts' => RadioCounts::getHours($this->station->id, $fromHour, $toHour),
        ];
    }

    /**
     * @return array ['saved' => int]
     * @throws HttpException
     */
    public function actionUpload()
    {
        $request = Yii::$app->request;
        $body = $request->getRawBody();
        if (strlen($body) > self::MAX_BODY) {
            throw new HttpException(413, 'A kérés legfeljebb ' . (self::MAX_BODY / 1024 / 1024) . ' MB lehet.');
        }

        $errors = [];
        $type = strtolower(trim(explode(';', (string)$request->getContentType())[0]));
        if ($type === 'application/json') {
            $data = json_decode($body, true);
            if (!is_array($data) || !isset($data['counts']) || !is_array($data['counts'])) {
                throw new BadRequestHttpException('JSON kell: {"counts": [{"hour": "2026-09-01T13:00:00Z", "count": 253}, …]}');
            }
            $counts = RadioCounts::parseItems($data['counts'], $errors);
            $errors = $this->numbered($errors, 1, 'elem');
        } elseif ($type === 'text/plain') {
            $counts = RadioCounts::parseRmob($body, $errors);
            $errors = $this->numbered($errors, 0, 'sor');
        } else {
            throw new HttpException(415, 'A Content-Type application/json vagy text/plain (RMOB .dat) legyen.');
        }

        // an hour can be sent while it is going on, but not later
        $latest = gmdate('Y-m-d H:00:00', time() + 3600);
        foreach (array_keys($counts) as $hour) {
            if ($hour > $latest) {
                $errors[] = 'Jövőbeli időpont: ' . str_replace(' ', 'T', $hour) . 'Z';
                break;
            }
        }
        if (count($counts) > RadioCounts::MAX_HOURS) {
            $errors[] = 'Egyszerre legfeljebb ' . RadioCounts::MAX_HOURS . ' óra küldhető.';
        }

        if ($errors) {
            Yii::$app->response->statusCode = 422;
            return [
                'name' => 'Unprocessable Entity',
                'message' => 'Hibás adatok, semmit nem mentettünk.',
                'status' => 422,
                // the first ones are enough to fix the sender
                'errors' => array_slice($errors, 0, 20),
            ];
        }

        $saved = RadioCounts::save($this->station->id, $counts);
        $this->station->updateAttributes(['last_upload_at' => new Expression('now()')]);

        return ['saved' => $saved];
    }

    /**
     * @param string[] $errors by index
     * @param int $add added to the index (for 1-based numbers)
     * @param string $what "sor" (line) or "elem" (item)
     * @return string[] e.g. "3. sor: …"
     */
    private function numbered(array $errors, int $add, string $what): array
    {
        $list = [];
        foreach ($errors as $index => $error) {
            $list[] = ($index + $add) . ". $what: $error";
        }

        return $list;
    }

    /**
     * @return string|null the token of the request
     */
    private function getToken(): ?string
    {
        $headers = Yii::$app->request->getHeaders();
        $authorization = $headers->get('Authorization')
            // Apache with PHP-FPM / CGI passes it only this way (or not at all, see README-radiometeor.md)
            ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null);
        if (is_string($authorization) && preg_match('/^Bearer\s+(\S+)$/i', trim($authorization), $m)) {
            return $m[1];
        }
        $token = $headers->get('X-Api-Token');

        return is_string($token) && $token !== '' ? trim($token) : null;
    }
}
