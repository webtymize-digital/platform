<?php

use App\Core\Tenancy\DatabaseContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** CRM: görev başlangıç/öncelik, potansiyel takip alanları, fırsat kaynak/olasılık, alan kuralları, e-posta durumu, bildirim ve e-posta hesabı tercihleri. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_tasks', function (Blueprint $table) {
            $table->timestamp('start_at')->nullable()->after('description');
            $table->string('priority', 10)->default('normal')->after('status'); // low | normal | high
            $table->timestamp('overdue_notified_at')->nullable();
        });

        Schema::table('crm_leads', function (Blueprint $table) {
            $table->string('interest', 200)->nullable()->after('phone');
            $table->date('last_contact_on')->nullable();
            $table->date('next_follow_up_on')->nullable();
        });

        Schema::table('crm_opportunities', function (Blueprint $table) {
            $table->foreignId('source_id')->nullable()->constrained('crm_options')->nullOnDelete();
            $table->unsignedTinyInteger('probability')->nullable();
        });

        Schema::table('crm_activities', function (Blueprint $table) {
            $table->string('status', 10)->nullable(); // e-postalar için: sent | failed
        });

        Schema::table('crm_user_preferences', function (Blueprint $table) {
            $table->boolean('notify_task_overdue')->default(true);
            $table->boolean('notify_record_assigned')->default(true);
            $table->boolean('notify_record_change')->default(true);
            $table->string('smtp_host', 200)->nullable();
            $table->unsignedSmallInteger('smtp_port')->nullable();
            $table->string('smtp_encryption', 10)->nullable(); // tls | ssl | null
            $table->string('smtp_username', 200)->nullable();
            $table->text('smtp_password')->nullable(); // şifreli saklanır
            $table->string('smtp_from', 200)->nullable();
        });

        Schema::create('crm_field_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('entity', 20); // lead | opportunity
            $table->string('field', 40);
            $table->boolean('required')->default(false);
            $table->boolean('hidden')->default(false);
            $table->timestamps();

            $table->unique(['organization_id', 'entity', 'field']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DatabaseContext::enableRowLevelSecurity('crm_field_rules');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_field_rules');
        Schema::table('crm_user_preferences', function (Blueprint $table) {
            $table->dropColumn(['notify_task_overdue', 'notify_record_assigned', 'notify_record_change', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password', 'smtp_from']);
        });
        Schema::table('crm_activities', fn (Blueprint $t) => $t->dropColumn('status'));
        Schema::table('crm_opportunities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_id');
            $table->dropColumn('probability');
        });
        Schema::table('crm_leads', fn (Blueprint $t) => $t->dropColumn(['interest', 'last_contact_on', 'next_follow_up_on']));
        Schema::table('crm_tasks', fn (Blueprint $t) => $t->dropColumn(['start_at', 'priority', 'overdue_notified_at']));
    }
};
