<?php

namespace app\components\discoveries\galaxy;

use app\components\discoveries\Topic;
use app\models\science\Analysis;
use yii\db\Query;

/**
 * Galaxy morphology: the shape, the light and the quality of every image of a galaxy, compared across the images.
 * Measured by the `galaxy_morphology` step of the worker (`science/worker/galaxy.py`), the measures are in Measures.
 */
class GalaxyMorphology extends Topic
{
    public function getTitle(): string
    {
        return 'Galaxismorfológia';
    }

    public function getDescription(): string
    {
        return 'A feltöltött észlelésekre alapozva a galaxisok alakja, mérete, iránya és a képek minősége, minden képen '
            . 'külön mérve és a képek között összehasonlítva.';
    }

    public function getUrl()
    {
        return ['/galaxy-morphology/index'];
    }

    public function getIcon(): string
    {
        return 'fa-circle-o-notch';
    }

    public function getImage(): ?string
    {
        // M 51 with the layers of its measurement
        return '/pictures/discoveries/galaxy-morphology.jpg';
    }

    public function getSummary(): ?string
    {
        $row = (new Query())
            ->select(['galaxies' => 'count(DISTINCT a.sky_object_id)', 'images' => 'count(DISTINCT a.image_id)'])
            ->from(['a' => Analysis::tableName()])
            ->innerJoin('images i', 'i.id = a.image_id')
            ->innerJoin('observations o', 'o.id = i.observe_id AND o.deleted_at IS NULL')
            ->where(['a.module' => Analysis::MODULE_GALAXY_MORPHOLOGY, 'a.status' => Analysis::STATUS_MEASURED])
            ->one();

        return "{$row['galaxies']} galaxis, {$row['images']} kép";
    }
}
