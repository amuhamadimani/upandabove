<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The ids ("W001", "SC01", 16 hex characters for an upload) are the ones the old CMS used, so its
 * data and screens carry over unchanged. A picture column (cover, image, logo) holds either a file
 * the website already has ("assets/...") or the id of an upload in `media`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('works', function (Blueprint $table) {
            $table->string('id', 16)->primary();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('client')->default('');
            $table->string('year')->default('');
            $table->text('info')->nullable();
            $table->text('result')->nullable();
            $table->string('cover')->default('');
            $table->boolean('featured')->default(false);
            $table->enum('status', ['Visible', 'Draft'])->default('Visible');
            $table->unsignedInteger('sort')->default(0);
            $table->string('updated_by')->default('');
            $table->dateTime('created_at', 3)->nullable();
            $table->dateTime('updated_at', 3)->nullable();
        });

        Schema::create('scopes', function (Blueprint $table) {
            $table->string('id', 16)->primary();
            $table->string('name')->unique();
            $table->enum('status', ['Active', 'Hidden'])->default('Active');
            $table->unsignedInteger('sort')->default(0);
        });

        Schema::create('work_scope', function (Blueprint $table) {
            $table->string('work_id', 16);
            $table->string('scope_id', 16);
            $table->unsignedInteger('sort')->default(0);
            $table->primary(['work_id', 'scope_id']);
            $table->foreign('work_id')->references('id')->on('works')->cascadeOnDelete();
            $table->foreign('scope_id')->references('id')->on('scopes')->restrictOnDelete();
        });

        Schema::create('gallery_images', function (Blueprint $table) {
            $table->string('id', 16)->primary();
            $table->string('work_id', 16);
            $table->string('image');
            $table->enum('width', ['Wide', 'Narrow'])->default('Wide');
            $table->unsignedInteger('sort')->default(0);
            $table->foreign('work_id')->references('id')->on('works')->cascadeOnDelete();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->string('id', 16)->primary();
            $table->string('name');
            $table->string('logo');
            $table->unsignedInteger('sort')->default(0);
            $table->string('updated_by')->default('');
            $table->dateTime('created_at', 3)->nullable();
            $table->dateTime('updated_at', 3)->nullable();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->char('id', 16)->primary();
            $table->enum('kind', ['work', 'client']);
            $table->string('mime', 64);
            $table->string('original_name');
            $table->unsignedInteger('bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('path');
            $table->dateTime('created_at', 3)->nullable();
        });

        Schema::create('changes', function (Blueprint $table) {
            $table->id();
            $table->dateTime('time', 3)->index();
            $table->string('by');
            $table->string('area', 32);
            $table->string('item_id', 64)->default('');
            $table->string('item');
            $table->string('action', 32);
            $table->text('detail')->nullable();
        });

        Schema::create('publishes', function (Blueprint $table) {
            $table->string('id', 16)->primary();
            $table->dateTime('time', 3)->index();
            $table->string('by');
            $table->text('summary')->nullable();
            $table->string('result', 32);
            $table->string('commit', 64)->default('');
            $table->longText('snapshot')->nullable(); // the website's content; empty for imported history
        });
    }

    public function down(): void
    {
        foreach (['publishes', 'changes', 'media', 'clients', 'gallery_images', 'work_scope', 'scopes', 'works'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
