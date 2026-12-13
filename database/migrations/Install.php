<?php

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use SamuelReichor\Llmify\Models\ContentSetting;
use SamuelReichor\Llmify\Models\GlobalSetting;
use SamuelReichor\Llmify\Services\SettingsService;

return new class extends Migration
{
    public function up(): void
    {
        $tablesCreated = false;
        $contentTable = new ContentSetting()->getTable();
        $globalTable = new GlobalSetting()->getTable();

        if (! Schema::hasTable($contentTable)) {
            $tablesCreated = true;
            Schema::create($contentTable, function (Blueprint $table) {
                $table->id();
                $table->boolean('enabled');
                $table->integer('siteId')->nullable();
                $table->unsignedSmallInteger('sortOrder')->nullable();
                $table->integer('groupId')->nullable();
                $table->string('elementType');
                $table->integer('entryTypeId')->nullable();
                $table->string('llmTitleSource')->nullable();
                $table->string('llmTitle')->nullable();
                $table->string('llmDescriptionSource')->nullable();
                $table->text('llmDescription')->nullable();
                $table->string('llmSectionTitle')->nullable();
                $table->text('llmSectionDescription')->nullable();
                $table->text('frontMatterFields')->nullable();
                $table->boolean('overrideFrontMatter')->default(false)->nullable();
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
            });
        }

        if (! Schema::hasTable($globalTable)) {
            $tablesCreated = true;
            Schema::create($globalTable, function (Blueprint $table) {
                $table->integer('siteId')->primary();
                $table->boolean('enabled');
                $table->boolean('enableLlmsTxt')->default(true);
                $table->string('llmTitle')->nullable();
                $table->text('llmDescription')->nullable();
                $table->text('llmNote')->nullable();
                $table->boolean('includeSocialLinks')->default(false);
                $table->text('socialLinks')->nullable();
                $table->text('frontMatterFields')->nullable();
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
                $table->foreign('siteId')->references('id')->on('sites')->cascadeOnDelete();
            });
        }

        if ($tablesCreated) {
            app(SettingsService::class)->ensureAllContentSettings();
            app(SettingsService::class)->ensureAllGlobalSettings();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(new ContentSetting()->getTable());
        Schema::dropIfExists(new GlobalSetting()->getTable());
    }
};
