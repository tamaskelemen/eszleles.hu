<?php

namespace app\components\discoveries;

/**
 * A research topic of Felfedezések (README-felfedezesek.md): galaxy morphology now, transients and photometry later.
 * A topic is this class (listed in Discoveries::TOPICS), its own controller and views, and its measuring step in the
 * worker (`science/worker/steps.py`).
 */
abstract class Topic
{
    /** @return string the title on the list of topics */
    abstract public function getTitle(): string;

    /** @return string one or two sentences about it */
    abstract public function getDescription(): string;

    /** @return array|string the route of its page */
    abstract public function getUrl();

    /** @return string a Font Awesome icon class */
    public function getIcon(): string
    {
        return 'fa-flask';
    }

    /** @return string|null the picture on top of its card on the list of topics (path under web/) */
    public function getImage(): ?string
    {
        return null;
    }

    /** @return string|null a short line with numbers, e.g. "12 galaxis, 48 kép" */
    public function getSummary(): ?string
    {
        return null;
    }
}
