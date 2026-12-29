<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'procurement';

    public function up(): void
    {
        Schema::connection(self::CONNECTION)->create('request_inquiries_detail', function (Blueprint $table): void {
            $table->id();
            // Null until the PR is tracked in request_inquiries (mail sent); lines exist for every PR.
            $table->unsignedBigInteger('request_inquiry_id')->nullable()->index();
            // B30BizDoc.BizDocId / B30BizDocDetail.RowId on Bravo
            $table->string('biz_doc_id_pr', 64)->index();
            $table->string('row_id_pr', 64)->unique();
            // Mirrors the PR header status on Bravo (B30BizDoc.DocStatus → B00DocStatus.DocStatusKey).
            $table->unsignedTinyInteger('doc_status')->index();
            $table->timestamps();

            $table->foreign('request_inquiry_id')
                ->references('id')->on('request_inquiries')
                ->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection(self::CONNECTION)->dropIfExists('request_inquiries_detail');
    }
};
