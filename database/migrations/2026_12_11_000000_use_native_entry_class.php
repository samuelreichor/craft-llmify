<?php

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use samuelreichor\llmify\Constants;

return new class extends Migration {
    public function up(): void
    {
        DB::table(Constants::TABLE_META)
            ->whereIn('elementType', ['craft\elements\Entry', 'craftelementsEntry'])
            ->update(['elementType' => Entry::class]);

        Schema::table(Constants::TABLE_META, function(Blueprint $table) {
            $table->string('elementType')->default(null)->change();
        });
    }
};
