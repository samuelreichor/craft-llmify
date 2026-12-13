<?php

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use SamuelReichor\Llmify\Models\ContentSetting;

return new class extends Migration
{
    public function up(): void
    {
        ContentSetting::whereIn('elementType', ['craft\elements\Entry', 'craftelementsEntry'])
            ->toBase()
            ->update(['elementType' => Entry::class]);

        Schema::table(new ContentSetting()->getTable(), function (Blueprint $table) {
            $table->string('elementType')->default(null)->change();
        });
    }
};
