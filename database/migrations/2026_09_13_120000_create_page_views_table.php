<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Defensive against the 13 Sep 2026 failed deploy: the first attempt
        // created this table before MySQL refused its composite unique index
        // ("Specified key was too long; max key length is 1000 bytes") and
        // the poller rolled the release back. If that half-migrated orphan
        // exists — and nothing has counted into it yet — drop and rebuild.
        if (Schema::hasTable('page_views') && ! Schema::hasColumn('page_views', 'dedupe_hash')) {
            if ((int) DB::table('page_views')->count() === 0) {
                Schema::drop('page_views');
            } else {
                throw new RuntimeException('page_views exists with rows but without dedupe_hash; refusing to touch it. Manual merge required.');
            }
        }

        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->date('viewed_on');
            $table->string('path', 190)->default('/');
            $table->string('referrer_host', 120)->default('');
            $table->string('utm_source', 100)->default('');
            $table->string('utm_medium', 100)->default('');
            $table->string('utm_campaign', 100)->default('');
            // md5 of (path|referrer|utm triple) — the real dedupe key.
            // (viewed_on, dedupe_hash) is 131 bytes and therefore indexable
            // on every engine this shared host runs, unlike the wide varchar
            // composite that broke the first deploy attempt.
            $table->char('dedupe_hash', 32);
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();

            $table->unique(['viewed_on', 'dedupe_hash'], 'page_views_day_dedupe_unique');
            $table->index(['viewed_on', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
    }
};
