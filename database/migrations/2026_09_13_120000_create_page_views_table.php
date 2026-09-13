<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->date('viewed_on');
            $table->string('path', 190)->default('/');
            $table->string('referrer_host', 120)->default('');
            $table->string('utm_source', 100)->default('');
            $table->string('utm_medium', 100)->default('');
            $table->string('utm_campaign', 100)->default('');
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();

            $table->unique(
                ['viewed_on', 'path', 'referrer_host', 'utm_source', 'utm_medium', 'utm_campaign'],
                'page_views_day_path_campaign_unique'
            );
            $table->index(['viewed_on', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
    }
};
