<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
        });
        DB::table('roles')->insert([['id' => 1, 'name' => 'developer'], ['id' => 2, 'name' => 'administrator']]);
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('role_id')->default(1)->constrained();
        });
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->string('environment')->default('production');
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });
        Schema::create('api_endpoints', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->text('url');
            $t->string('method', 10)->default('GET');
            $t->text('headers')->nullable();
            $t->text('body')->nullable();
            $t->unsignedSmallInteger('expected_status')->default(200);
            $t->unsignedInteger('interval_seconds')->default(300);
            $t->unsignedSmallInteger('timeout_seconds')->default(10);
            $t->unsignedInteger('slow_threshold_ms')->default(1000);
            $t->unsignedSmallInteger('failure_threshold')->default(3);
            $t->unsignedInteger('consecutive_failures')->default(0);
            $t->boolean('active')->default(true);
            $t->string('availability')->default('unknown');
            $t->timestamp('next_check_at')->nullable()->index();
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('monitoring_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_endpoint_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('status_code')->nullable();
            $t->unsignedInteger('response_time_ms');
            $t->unsignedBigInteger('response_size')->default(0);
            $t->boolean('success');
            $t->string('error')->nullable();
            $t->timestamp('checked_at');
            $t->index(['api_endpoint_id', 'checked_at']);
            $t->index('checked_at');
        });
        Schema::create('incidents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_endpoint_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('status')->default('investigating');
            $t->text('error_details')->nullable();
            $t->timestamp('started_at');
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->index(['api_endpoint_id', 'resolved_at']);
        });
        Schema::create('incident_updates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $t->string('status');
            $t->text('message');
            $t->timestamps();
        });
        Schema::create('api_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('prefix', 16);
            $t->string('key_hash', 64)->unique();
            $t->json('scopes');
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('notification_configurations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('api_endpoint_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('channel');
            $t->text('destination');
            $t->json('events');
            $t->unsignedSmallInteger('failure_threshold')->default(3);
            $t->unsignedInteger('slow_threshold_ms')->default(1000);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('notification_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('notification_configuration_id')->constrained()->cascadeOnDelete();
            $t->string('event_key')->unique();
            $t->json('payload');
            $t->string('status')->default('pending');
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->string('error')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');
            $t->string('resource');
            $t->unsignedBigInteger('resource_id')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'notification_logs', 'notification_configurations', 'api_keys', 'incident_updates', 'incidents', 'monitoring_results', 'api_endpoints', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('role_id'));
        Schema::dropIfExists('roles');
    }
};
