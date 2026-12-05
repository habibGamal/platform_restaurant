<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Raw mirror of POS documents the platform keeps but does not aggregate yet
 * (audit_log, revenue, revenue_type, product_group). Before this table they
 * were rejected as an unknown type and retried by the POS forever.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wh_documents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id')->index();
            $t->unsignedBigInteger('branch_id');
            $t->string('doc_type', 32);
            $t->char('uuid', 36);
            $t->unsignedBigInteger('source_version');
            $t->date('business_date')->nullable();
            $t->json('data')->nullable();
            $t->timestamp('ingested_at')->nullable();
            $t->softDeletes();
            $t->unique(['branch_id', 'doc_type', 'uuid']);
            $t->index(['branch_id', 'doc_type', 'business_date']);
            $t->foreign('branch_id', 'wh_documents_branch_owner_foreign')
                ->references('id')->on('branches')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_documents');
    }
};
