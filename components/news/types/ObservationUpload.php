<?php

namespace app\components\news\types;

use app\components\news\FeedComments;
use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\NewsItem;
use app\models\Observe;
use Yii;

/**
 * Someone uploaded observations. The uploads of a user within NewsType::GROUP_HOURS make one item, the ids are in
 * payload `observation_ids`, the subject is the latest one. Deleted observations are simply left out.
 */
class ObservationUpload extends NewsType
{
    const KEY = 'observation_upload';

    /**
     * @inheritdoc
     */
    public function getKey()
    {
        return self::KEY;
    }

    /**
     * @inheritdoc
     */
    public function getLabel()
    {
        return 'Észlelés feltöltése';
    }

    /**
     * @inheritdoc
     */
    public function getGroup()
    {
        return NewsTypes::GROUP_COMMUNITY;
    }

    /**
     * Fills the subject with the observations still there, latest first, and loads the comment boxes.
     *
     * @inheritdoc
     */
    public function prepare(array $items)
    {
        $ids = [];
        foreach ($items as $item) {
            $ids = array_merge($ids, $item->getPayloadValue('observation_ids', []));
        }

        $observations = Observe::find()
            ->andWhere(['id' => array_unique($ids)])
            ->with('thumbnail', 'medium')
            ->indexBy('id')
            ->all();

        foreach ($items as $item) {
            $item->subject = [];
            foreach (array_reverse($item->getPayloadValue('observation_ids', [])) as $id) {
                if (isset($observations[$id])) {
                    $item->subject[] = $observations[$id];
                }
            }
        }

        // a single upload gets the comment box, a group does not (its thumbnails lead to the observations)
        $targets = [];
        foreach ($items as $item) {
            if (count($item->subject) === 1 && $item->user !== null) {
                $targets[] = [$item, $item->subject[0]];
            }
        }
        FeedComments::load($targets);
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        return !empty($item->subject) && $item->user !== null;
    }

    /**
     * Called after an observation is uploaded on the site (not by the imports). A failure is only logged, it must not
     * break the upload.
     *
     * @param Observe $observation
     * @param string|null $at see NewsType::recordGrouped()
     */
    public static function record(Observe $observation, $at = null)
    {
        try {
            self::recordGrouped([
                'type' => self::KEY,
                'user_id' => $observation->observer_id,
                'subject_type' => 'observation',
                'subject_id' => $observation->id,
            ], ['type', 'user_id'], 'observation_ids', $observation->id, $at);
        } catch (\Exception $e) {
            Yii::error($e, __METHOD__);
        }
    }
}
