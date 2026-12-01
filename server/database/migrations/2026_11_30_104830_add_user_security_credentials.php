<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
  public function up(): void
  {
    Schema::table("users", function (Blueprint $table): void {
      $table->text("otp_secret")->nullable();
      $table->text("otp_recovery_codes")->nullable();
      $table->timestamp("otp_confirmed_at")->nullable();
      $table->unsignedBigInteger("otp_last_counter")->nullable();
      $table->string("passkey_user_handle", 64)->nullable()->unique();
    });

    Schema::create("passkeys", function (Blueprint $table): void {
      $table->id();
      $table->foreignId("user_id")->constrained()->cascadeOnDelete();
      $table->string("name", 100);
      $table->text("credential_id");
      $table->char("credential_hash", 64)->unique();
      $table->text("public_key");
      $table->unsignedBigInteger("sign_count")->default(0);
      $table->json("transports")->nullable();
      $table->timestamp("last_used_at")->nullable();
      $table->timestamps();
    });
  }

  public function down(): void
  {
    Schema::dropIfExists("passkeys");
    Schema::table("users", function (Blueprint $table): void {
      $table->dropUnique(["passkey_user_handle"]);
      $table->dropColumn(["otp_secret", "otp_recovery_codes", "otp_confirmed_at", "otp_last_counter", "passkey_user_handle"]);
    });
  }
};
