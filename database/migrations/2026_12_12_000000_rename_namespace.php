<?php

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Support\Facades\ProjectConfig;
use Illuminate\Support\Facades\DB;
use SamuelReichor\Llmify\Fields\LlmifySettingsField;

return new class extends Migration
{
    public function up(): void
    {
        $oldType = 'samuelreichor\llmify\fields\LlmifySettingsField';

        DB::table('fields')->where('type', $oldType)->update(['type' => LlmifySettingsField::class]);

        // Project config changes are applied once, by the environment that runs the update first.
        if (version_compare((string) ProjectConfig::get('plugins.llmify.schemaVersion', true), '3.0.1', '>=')) {
            return;
        }

        foreach (ProjectConfig::get('fields') ?? [] as $uid => $field) {
            if (($field['type'] ?? null) === $oldType) {
                ProjectConfig::set("fields.$uid.type", LlmifySettingsField::class, 'Rename the LLMify Settings field type');
            }
        }
    }
};
