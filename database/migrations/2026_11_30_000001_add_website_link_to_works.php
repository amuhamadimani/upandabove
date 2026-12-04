<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A work's optional button to the client's website. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('works', function (Blueprint $table) {
            $table->string('link_url', 300)->default('')->after('result');
            $table->string('link_label', 40)->default('')->after('link_url');
        });
    }

    public function down(): void
    {
        Schema::table('works', fn (Blueprint $table) => $table->dropColumn(['link_url', 'link_label']));
    }
};
