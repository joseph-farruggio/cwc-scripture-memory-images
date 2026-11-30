<?php

namespace App\Scripture;

use Carbon\Carbon;

class ScriptureSelector
{
    public function __construct(private ScriptureCatalog $catalog) {}

    /**
     * The active image is the latest dated file that is not in the future
     * for the configured application timezone. Rotation dates come from the
     * filenames, not from a fixed interval. When every dated file is still
     * in the future (or the directory is empty), the configured fallback is
     * used. When the schedule is exhausted, the latest image stays active
     * and nextRotation is null.
     */
    public function select(?Carbon $now = null): ScriptureSelection
    {
        $timezone = (string) config('app.timezone');
        $today = ($now ?? Carbon::now($timezone))->timezone($timezone)->toDateString();

        $current = null;
        $next = null;

        foreach ($this->catalog->datedImages() as $image) {
            if ($image->date <= $today) {
                $current = $image;

                continue;
            }

            $next ??= $image->date;
        }

        if ($current === null) {
            $current = $this->catalog->fallback();
        }

        return new ScriptureSelection($current, $next);
    }
}
