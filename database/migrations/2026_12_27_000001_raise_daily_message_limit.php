<?php

declare(strict_types=1);

use App\Services\ContactPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Everyone may receive up to 20 promotions a day (previously 3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('daily_message_limit')->default(ContactPolicy::MAX_DAILY_LIMIT)->change();
        });

        DB::table('users')->where('daily_message_limit', '!=', ContactPolicy::MAX_DAILY_LIMIT)
            ->update(['daily_message_limit' => ContactPolicy::MAX_DAILY_LIMIT]);

        DB::table('settings')->updateOrInsert(
            ['key' => 'messaging.daily_limit'],
            ['value' => json_encode(ContactPolicy::MAX_DAILY_LIMIT), 'created_at' => now(), 'updated_at' => now()],
        );

        Cache::forget('settings:all');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('daily_message_limit')->default(3)->change();
        });
    }
};
