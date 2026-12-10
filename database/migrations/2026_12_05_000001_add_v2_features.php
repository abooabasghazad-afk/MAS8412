<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مهاجرت نسخهٔ ۲ — ویژگی‌های جدید MAS:
 * حالت‌های اتاق، اشتراک صفحه، رای‌گیری، پرسش کلاس، پشتیبانی، تنظیمات سایت و کاربر.
 * همه ستون‌ها با پیش‌فرض اضافه می‌شوند تا اطلاعات فعلی از دست نرود.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── اتاق: حالت اتاق + اشتراک صفحه ──
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('room_mode', 32)->default('custom')->after('order_mode');
            $table->string('custom_mode_label', 120)->default('')->after('room_mode');
            $table->json('mode_config')->nullable()->after('custom_mode_label');
            $table->boolean('screen_share_enabled')->default(false)->after('mode_config');
        });

        // ── سخنران: تیم (مناظره) + نامزد (انتخابات) ──
        Schema::table('speakers', function (Blueprint $table) {
            $table->string('team', 64)->default('')->after('description');
            $table->boolean('is_candidate')->default(false)->after('team');
        });

        // ── کاربر: تنظیمات حرفه‌ای ──
        Schema::table('users', function (Blueprint $table) {
            $table->string('preferred_language', 8)->default('fa')->after('calendar');
            $table->string('theme', 16)->default('dark')->after('preferred_language');
            $table->boolean('notifications_enabled')->default(true)->after('theme');
            $table->json('room_defaults')->nullable()->after('notifications_enabled');
        });

        // ── تنظیمات سایت (قابل ویرایش از پنل مدیر) ──
        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key', 64)->unique();
            $table->text('setting_value')->default('');
            $table->bigInteger('updated_at_ms')->default(0);
        });

        // ── پشتیبانی: تیکت + پیام ──
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject', 200)->default('');
            $table->string('status', 16)->default('open')->index(); // open | answered | closed
            $table->bigInteger('created_at_ms');
            $table->bigInteger('updated_at_ms');
            $table->bigInteger('last_message_at_ms')->default(0);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_role', 16)->default('user'); // user | admin
            $table->text('message');
            $table->bigInteger('created_at_ms');
            $table->index(['ticket_id', 'created_at_ms'], 'ix_support_messages_ticket_created');
        });

        // ── انتخابات: رای تماشاگران ──
        Schema::create('room_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->foreignId('candidate_speaker_id')->constrained('speakers')->cascadeOnDelete();
            $table->string('voter_key', 128)->default('');
            $table->bigInteger('created_at_ms');
            $table->unique(['room_id', 'voter_key'], 'uq_room_votes_room_voter');
            $table->index(['room_id', 'candidate_speaker_id'], 'ix_room_votes_room_candidate');
        });

        // ── کلاس: پرسش و پاسخ ──
        Schema::create('room_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->string('author_name', 120)->default('');
            $table->text('text');
            $table->string('status', 16)->default('pending'); // pending | answered | closed
            $table->bigInteger('created_at_ms');
            $table->bigInteger('updated_at_ms');
            $table->index(['room_id', 'created_at_ms'], 'ix_room_questions_room_created');
        });

        // ── اشتراک صفحه: نشست + سیگنالینگ (WebRTC با Polling) ──
        Schema::create('screen_share_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->string('sharer_type', 16)->default('owner'); // owner | speaker
            $table->unsignedBigInteger('sharer_id')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->bigInteger('started_at_ms');
            $table->bigInteger('ended_at_ms')->default(0);
        });

        Schema::create('screen_share_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('screen_share_sessions')->cascadeOnDelete();
            $table->string('from_role', 16)->default('sharer'); // sharer | viewer
            $table->string('viewer_key', 128)->default(''); // گیرنده/فرستندهٔ سیگنال
            $table->string('signal_type', 16)->default('offer'); // offer | answer | ice | bye | hello
            $table->json('payload')->nullable();
            $table->bigInteger('created_at_ms');
            $table->index(['session_id', 'id'], 'ix_screen_signals_session_id');
            $table->index(['session_id', 'viewer_key'], 'ix_screen_signals_viewer');
        });

        // ── کلاس: حضور و غیاب تماشاگران ──
        Schema::create('room_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->string('viewer_key', 128);
            $table->string('display_name', 120)->default('');
            $table->bigInteger('first_seen_ms');
            $table->bigInteger('last_seen_ms');
            $table->unique(['room_id', 'viewer_key'], 'uq_room_attendance_viewer');
            $table->index(['room_id', 'last_seen_ms'], 'ix_room_attendance_last_seen');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_attendance');
        Schema::dropIfExists('screen_share_signals');
        Schema::dropIfExists('screen_share_sessions');
        Schema::dropIfExists('room_questions');
        Schema::dropIfExists('room_votes');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('site_settings');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['preferred_language', 'theme', 'notifications_enabled', 'room_defaults']);
        });
        Schema::table('speakers', function (Blueprint $table) {
            $table->dropColumn(['team', 'is_candidate']);
        });
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn(['room_mode', 'custom_mode_label', 'mode_config', 'screen_share_enabled']);
        });
    }
};
