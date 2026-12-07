<?php

namespace app\models;

use Yii;
use yii\db\Expression;

/**
 * A radio meteor detector (RMOB station), added by the admins (README-radiometeor.md). Its hourly counts are in
 * `radio_meteor_counts` (components/radio/RadioCounts), sent by the station through the API with its own token.
 *
 * @property int $id
 * @property string $name
 * @property string|null $location_name
 * @property float $latitude
 * @property float $longitude
 * @property string|null $frequency_mhz
 * @property string|null $transmitter the transmitter listened to, a key of TRANSMITTERS
 * @property int|null $antenna_azimuth the direction of the antenna (0 = north, 90 = east), for the coverage map
 * @property string|null $antenna
 * @property string|null $receiver
 * @property string|null $rmob_url
 * @property string|null $description
 * @property string|null $api_token_hash SHA-256 of the token, the token itself is never stored
 * @property string|null $api_token_hint its last 4 characters
 * @property string|null $api_token_created_at
 * @property string|null $last_upload_at
 * @property int|null $created_by
 * @property string $created_at
 * @property string $updated_at
 */
class RadioStation extends \yii\db\ActiveRecord
{
    use SoftDelete;

    /** the beginning of every token, so it can be recognised (e.g. by secret scanners) */
    const TOKEN_PREFIX = 'rmt_';

    /**
     * The transmitters the stations listen to (forward scatter), for the map of where a station can detect meteors
     * (web/js/radio-coverage.js). `sector`: the azimuths [from, to] (clockwise, degrees) the transmitter beams to,
     * weaker outside them; null: all around.
     */
    const TRANSMITTERS = [
        'graves' => [
            'name' => 'GRAVES',
            'place' => 'Broye-lès-Pesmes, Franciaország',
            'latitude' => 47.3480,
            'longitude' => 5.5151,
            'frequency_mhz' => 143.05,
            // the phased arrays sweep the southern half of the sky
            'sector' => [90, 270],
        ],
    ];

    public static function tableName()
    {
        return 'radio_stations';
    }

    /**
     * @return RadioStationsQuery
     */
    public static function find()
    {
        return new RadioStationsQuery(get_called_class());
    }

    public function rules()
    {
        return [
            [['name', 'latitude', 'longitude'], 'required', 'message' => 'A mező kitöltése kötelező!'],
            [['name', 'location_name'], 'string', 'max' => 120],
            [['antenna', 'receiver'], 'string', 'max' => 255],
            [['description'], 'string'],
            [['name', 'location_name', 'antenna', 'receiver', 'rmob_url', 'description'], 'trim'],
            [['location_name', 'antenna', 'receiver', 'rmob_url', 'description', 'frequency_mhz'], 'default', 'value' => null],
            [['latitude'], 'number', 'min' => -90, 'max' => 90, 'message' => 'Adj meg egy számot -90 és 90 között!'],
            [['longitude'], 'number', 'min' => -180, 'max' => 180, 'message' => 'Adj meg egy számot -180 és 180 között!'],
            [['frequency_mhz'], 'number', 'min' => 0, 'max' => 100000, 'message' => 'Adj meg egy frekvenciát MHz-ben!'],
            [['transmitter', 'antenna_azimuth'], 'default', 'value' => null],
            [['transmitter'], 'in', 'range' => array_keys(self::TRANSMITTERS), 'message' => 'Válassz a listából!'],
            [['antenna_azimuth'], 'integer', 'min' => 0, 'max' => 359, 'message' => 'Adj meg egy egész számot 0 és 359 között!',
                'tooSmall' => 'Adj meg egy egész számot 0 és 359 között!', 'tooBig' => 'Adj meg egy egész számot 0 és 359 között!'],
            [['rmob_url'], 'string', 'max' => 500],
            [['rmob_url'], 'url', 'defaultScheme' => 'https', 'message' => 'Adj meg egy érvényes címet!'],
        ];
    }

    public function attributeLabels()
    {
        return [
            'name' => 'Név',
            'location_name' => 'Helyszín',
            'latitude' => 'Szélesség (°)',
            'longitude' => 'Hosszúság (°)',
            'frequency_mhz' => 'Frekvencia (MHz)',
            'transmitter' => 'Adó',
            'antenna_azimuth' => 'Antenna iránya (°)',
            'antenna' => 'Antenna',
            'receiver' => 'Vevő',
            'rmob_url' => 'RMOB oldal',
            'description' => 'Leírás',
            'last_upload_at' => 'Utolsó feltöltés',
        ];
    }

    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if ($insert && $this->created_by === null && Yii::$app->has('user') && !Yii::$app->user->isGuest) {
            $this->created_by = (int)Yii::$app->user->id;
        }
        $this->updated_at = new Expression('now()');

        return true;
    }

    /**
     * A new API token for the station; the old one stops working. The token is returned once, only its hash is kept.
     * @return string
     */
    public function generateApiToken(): string
    {
        $token = self::TOKEN_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->updateAttributes([
            'api_token_hash' => hash('sha256', $token),
            'api_token_hint' => substr($token, -4),
            'api_token_created_at' => new Expression('now()'),
        ]);

        return $token;
    }

    /**
     * The token stops working, no new one is made.
     */
    public function revokeApiToken(): void
    {
        $this->updateAttributes(['api_token_hash' => null, 'api_token_hint' => null, 'api_token_created_at' => null]);
    }

    /**
     * @param string $token
     * @return RadioStation|null the (not deleted) station of the token
     */
    public static function findByApiToken(string $token): ?RadioStation
    {
        if (strpos($token, self::TOKEN_PREFIX) !== 0) {
            return null;
        }

        return self::find()->andWhere(['api_token_hash' => hash('sha256', $token)])->one();
    }

    /**
     * The token goes with the station: a deleted station can not send data.
     */
    protected function afterSoftDelete($at, $by)
    {
        $this->revokeApiToken();
    }

    /**
     * @return string e.g. "47,4979° É, 19,0402° K"
     */
    public function getCoordinates(): string
    {
        $format = function ($value) {
            return number_format(abs((float)$value), 4, ',', '') . '°';
        };

        return $format($this->latitude) . ' ' . ($this->latitude >= 0 ? 'É' : 'D') . ', '
            . $format($this->longitude) . ' ' . ($this->longitude >= 0 ? 'K' : 'Ny');
    }

    /**
     * @return string|null e.g. "143,05 MHz"
     */
    public function getFrequency(): ?string
    {
        if ($this->frequency_mhz === null) {
            return null;
        }

        return rtrim(rtrim(number_format((float)$this->frequency_mhz, 4, ',', ' '), '0'), ',') . ' MHz';
    }

    /**
     * @return array|null the transmitter the station listens to, see TRANSMITTERS
     */
    public function getTransmitter(): ?array
    {
        return self::TRANSMITTERS[$this->transmitter] ?? null;
    }

    /**
     * @return string[] key => label, for a dropdown
     */
    public static function getTransmitterOptions(): array
    {
        return array_map(function (array $transmitter) {
            return $transmitter['name'] . ' (' . $transmitter['place'] . ')';
        }, self::TRANSMITTERS);
    }

    /**
     * @return string|null e.g. "270° (Ny)"
     */
    public function getAntennaDirection(): ?string
    {
        if ($this->antenna_azimuth === null) {
            return null;
        }
        $points = ['É', 'ÉK', 'K', 'DK', 'D', 'DNy', 'Ny', 'ÉNy'];

        return (int)$this->antenna_azimuth . '° (' . $points[(int)round($this->antenna_azimuth / 45) % 8] . ')';
    }
}
