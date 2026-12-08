<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ems_ballot_design_versions', function (Blueprint $table): void {
            $table->string('election_id', 64);
            $table->unsignedInteger('sequence');
            $table->char('sha256', 64);
            $table->char('parent_sha256', 64);
            $table->longText('definition');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at');
            $table->primary(['election_id', 'sequence']);
            $table->unique(['election_id', 'sha256']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ems_ballot_design_versions');
    }
};
