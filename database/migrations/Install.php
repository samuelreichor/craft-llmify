<?php

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\Llmify;

return new class extends Migration {
    public function up(): void
    {
        $tablesCreated = false;

        if (!Schema::hasTable(Constants::TABLE_META)) {
            $tablesCreated = true;
            Schema::create(Constants::TABLE_META, function(Blueprint $table) {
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

        if (!Schema::hasTable(Constants::TABLE_GLOBALS)) {
            $tablesCreated = true;
            Schema::create(Constants::TABLE_GLOBALS, function(Blueprint $table) {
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
            Llmify::getInstance()->settings->setAllContentSettings();
            Llmify::getInstance()->settings->setAllGlobalSettings();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(Constants::TABLE_META);
        Schema::dropIfExists(Constants::TABLE_GLOBALS);
    }
};
