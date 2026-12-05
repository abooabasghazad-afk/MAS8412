<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نسخهٔ دوم سامانه MAS:
 * - حالت‌های اتاق (شخصی، مناظره، انتخابات، ارائه، کلاس، هم‌اندیشی) و تنظیمات هر حالت
 * - اشتراک زندهٔ صفحه‌نمایش (WebRTC) برای مالک و سخنران
 * - مرحله‌های فرعی تایمر (نقد مناظره / پرسش‌وپاسخ) و بالا بردن دست در کلاس/هم‌اندیشی
 * - تنظیمات حرفه‌ای کاربر، زبان، و سهمیه‌های اختصاصی قابل مدیریت توسط مدیر
 * - چت پشتیبانی داخل سایت، یادداشت‌های هم‌اندیشی و تنظیمات سراسری سایت
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('room_mode', 24)->default('custom')->index();
            $table->text('mode_settings')->nullable();
            $table->string('locale', 8)->default('fa');
            $table->boolean('screen_share_enabled')->default(true);
            $table->boolean('speaker_screen_share_enabled')->default(true);
            $table->boolean('screen_share_active')->default(false);
            $table->string('screen_share_owner_type', 16)->default('');
            $table->foreignId('screen_share_speaker_id')->nullable()->constrained('speakers')->nullOnDelete();
            $table->boolean('screen_share_with_audio')->default(false);
            $table->bigInteger('screen_share_started_at_ms')->default(0);
        });

        Schema::table('room_states', function (Blueprint $table) {
            $table->string('phase', 16)->default('main');
            $table->boolean('phase_running')->default(false);
            $table->bigInteger('phase_started_at_ms')->default(0);
            $table->bigInteger('phase_elapsed_ms')->default(0);
            $table->integer('phase_limit_seconds')->default(0);
            $table->boolean('soft_time_up')->default(false);
        });

        Schema::table('speakers', function (Blueprint $table) {
            $table->string('side', 32)->default('');
            $table->string('slogan', 255)->default('');
            $table->bigInteger('hand_raised_at_ms')->default(0);
            $table->string('hand_note', 500)->default('');
            $table->bigInteger('attendance_ms')->default(0);
            $table->index(['room_id', 'hand_raised_at_ms'], 'ix_speakers_room_hand_raised');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 8)->default('fa');
            $table->string('number_format', 16)->default('persian');
            $table->string('theme', 16)->default('dark');
            $table->string('font_scale', 16)->default('normal');
            $table->text('preferences')->nullable();
            $table->text('default_room_settings')->nullable();
            $table->integer('max_rooms_override')->nullable();
            $table->integer('max_storage_mb_override')->nullable();
            $table->integer('max_room_capacity_override')->nullable();
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->text('value')->nullable();
            $table->bigInteger('updated_at_ms');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('room_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->foreignId('speaker_id')->nullable()->constrained('speakers')->nullOnDelete();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name', 120)->default('');
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->bigInteger('created_at_ms')->index();
            $table->bigInteger('updated_at_ms');
            $table->index(['room_id', 'is_pinned', 'id'], 'ix_room_notes_room_pinned');
        });

        Schema::create('hand_raise_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->foreignId('speaker_id')->nullable()->constrained('speakers')->cascadeOnDelete();
            $table->string('requester_name', 120)->default('');
            $table->string('note', 500)->default('');
            $table->string('client_key_hash', 64)->nullable()->index();
            $table->string('status', 16)->default('pending')->index();
            $table->bigInteger('created_at_ms');
            $table->bigInteger('resolved_at_ms')->default(0);
            $table->index(['room_id', 'status', 'id'], 'ix_hand_raise_room_status');
        });

        Schema::create('support_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject', 160);
            $table->string('category', 32)->default('general');
            $table->string('priority', 16)->default('normal');
            $table->string('status', 16)->default('open')->index();
            $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('user_unread_count')->default(0);
            $table->integer('admin_unread_count')->default(0);
            $table->bigInteger('last_message_at_ms')->default(0);
            $table->string('last_message_preview', 200)->default('');
            $table->bigInteger('closed_at_ms')->default(0);
            $table->bigInteger('created_at_ms');
            $table->bigInteger('updated_at_ms')->index();
            $table->integer('version')->default(1);
            $table->index(['user_id', 'updated_at_ms'], 'ix_support_threads_user_updated');
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('support_threads')->cascadeOnDelete();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_role', 16)->default('user');
            $table->text('body');
            $table->bigInteger('created_at_ms');
            $table->bigInteger('read_at_ms')->default(0);
            $table->index(['thread_id', 'id'], 'ix_support_messages_thread_id');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_calendar_valid');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS calendar_valid');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_calendar_valid_v2 CHECK (calendar IN ('jalali','gregorian','hijri'))");
            $checks = [
                'users' => [
                    'users_locale_valid' => "locale IN ('fa','en','ar')",
                    'users_theme_valid' => "theme IN ('dark','light','system')",
                    'users_number_format_valid' => "number_format IN ('persian','latin','arabic')",
                    'users_font_scale_valid' => "font_scale IN ('small','normal','large')",
                ],
                'rooms' => [
                    'rooms_mode_valid' => "room_mode IN ('custom','debate','election','presentation','classroom','brainstorming')",
                    'rooms_locale_valid' => "locale IN ('fa','en','ar')",
                    'rooms_share_owner_valid' => "screen_share_owner_type IN ('','owner','speaker')",
                ],
                'room_states' => [
                    'room_states_phase_valid' => "phase IN ('main','rebuttal','qa')",
                ],
                'hand_raise_requests' => [
                    'hand_raise_status_valid' => "status IN ('pending','approved','dismissed','cancelled')",
                ],
                'support_threads' => [
                    'support_threads_status_valid' => "status IN ('open','answered','closed')",
                    'support_threads_priority_valid' => "priority IN ('low','normal','high')",
                    'support_threads_unread_non_negative' => 'user_unread_count >= 0 AND admin_unread_count >= 0',
                ],
                'support_messages' => [
                    'support_messages_role_valid' => "sender_role IN ('user','admin','system')",
                ],
            ];
            foreach ($checks as $table => $constraints) {
                foreach ($constraints as $name => $expr) {
                    DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expr})");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_calendar_valid_v2');
            DB::statement("ALTER TABLE users ADD CONSTRAINT calendar_valid CHECK (calendar IN ('jalali','gregorian'))");
        }
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_threads');
        Schema::dropIfExists('hand_raise_requests');
        Schema::dropIfExists('room_notes');
        Schema::dropIfExists('site_settings');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'locale', 'number_format', 'theme', 'font_scale', 'preferences',
                'default_room_settings', 'max_rooms_override', 'max_storage_mb_override',
                'max_room_capacity_override',
            ]);
        });

        Schema::table('speakers', function (Blueprint $table) {
            $table->dropIndex('ix_speakers_room_hand_raised');
            $table->dropColumn(['side', 'slogan', 'hand_raised_at_ms', 'hand_note', 'attendance_ms']);
        });

        Schema::table('room_states', function (Blueprint $table) {
            $table->dropColumn([
                'phase', 'phase_running', 'phase_started_at_ms', 'phase_elapsed_ms',
                'phase_limit_seconds', 'soft_time_up',
            ]);
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('screen_share_speaker_id');
            $table->dropColumn([
                'room_mode', 'mode_settings', 'locale', 'screen_share_enabled',
                'speaker_screen_share_enabled', 'screen_share_active', 'screen_share_owner_type',
                'screen_share_with_audio', 'screen_share_started_at_ms',
            ]);
        });
    }
};
