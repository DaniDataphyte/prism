<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class CollectionSettings
{
    public static function interval(): ?int
    {
        return DB::table('collection_settings')->where('id', 1)->value('refresh_minutes');
    }

    public static function setInterval(?int $minutes): void
    {
        DB::transaction(function () use ($minutes) {
            $setting = DB::table('collection_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
            if ($setting->refresh_minutes === $minutes) {
                return;
            }
            foreach (Project::whereNotNull('next_collection_at')->orderBy('id')->lockForUpdate()->get() as $project) {
                $projectMinutes = (int) $project->getRawOriginal('refresh_minutes');
                $lastPlanned = $project->next_collection_at->copy()->subMinutes($setting->refresh_minutes ?? $projectMinutes);
                $project->update(['next_collection_at' => $lastPlanned->addMinutes($minutes ?? $projectMinutes)]);
            }
            DB::table('collection_settings')->where('id', 1)->update(['refresh_minutes' => $minutes]);
        }, 3);
    }
}
