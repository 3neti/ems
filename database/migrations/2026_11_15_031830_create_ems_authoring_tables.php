<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('ems_active')->default(false));
        Schema::create('ems_memberships', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users');
            $table->char('election_hash', 64);
            $table->string('election_code');
            $table->string('role', 24);
            $table->primary(['user_id', 'election_hash']);
        });
        Schema::create('ems_elections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code');
            $table->char('code_hash', 64)->unique();
        });
        Schema::create('ems_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('election_id')->constrained('ems_elections');
            $table->foreignUuid('parent_id')->nullable()->constrained('ems_revisions');
            $table->unsignedInteger('number');
            $table->string('title');
            $table->date('election_date');
            $table->text('languages');
            $table->boolean('demonstration')->default(true);
            $table->string('state', 24)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->longText('dependencies');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique(['election_id', 'number']);
        });
        Schema::create('ems_source_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('revision_id')->constrained('ems_revisions');
            $table->unsignedInteger('revision_version');
            $table->longText('source_bytes');
            $table->char('sha256', 64);
            $table->string('source_reference', 500);
            $table->string('source_version', 100);
            $table->string('cluster_id', 100);
            $table->string('label', 200);
            $table->foreignId('imported_by')->constrained('users');
            $table->timestamps();
            $table->unique(['revision_id', 'revision_version']);
        });
        Schema::create('ems_validation_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('ems_source_imports');
            $table->string('status', 24);
            $table->longText('issues');
            $table->foreignId('reviewed_by')->constrained('users');
            $table->string('review_reference', 500);
            $table->timestamp('created_at');
        });
        Schema::create('ems_generation_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('revision_id')->constrained('ems_revisions');
            $table->foreignUuid('source_id')->constrained('ems_source_imports');
            $table->char('bundle_id', 64)->unique();
            $table->string('status', 32);
            $table->text('error')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('ems_authoring_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('election_code');
            $table->foreignId('actor_id')->constrained('users');
            $table->string('action', 80);
            $table->longText('details');
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['ems_authoring_events', 'ems_generation_runs', 'ems_validation_runs', 'ems_source_imports', 'ems_revisions', 'ems_elections', 'ems_memberships'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ems_active'));
    }
};
