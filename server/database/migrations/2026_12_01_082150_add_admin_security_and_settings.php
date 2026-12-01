<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
  public function up(): void
  {
    Schema::table("admin_users", function (Blueprint $table): void {
      $table->text("otp_secret")->nullable();
      $table->text("otp_recovery_codes")->nullable();
      $table->timestamp("otp_confirmed_at")->nullable();
      $table->unsignedBigInteger("otp_last_counter")->nullable();
      $table->string("passkey_user_handle", 64)->nullable()->unique();
      $table->string("avatar_disk", 30)->nullable();
      $table->text("avatar_path")->nullable();
    });
    Schema::table("passkeys", function (Blueprint $table): void {
      $table->unsignedBigInteger("user_id")->nullable()->change();
      $table->foreignId("admin_user_id")->nullable()->constrained("admin_users")->cascadeOnDelete();
    });
  }

  public function down(): void
  {
    // 回滚会移除管理员凭据，保留原有会员 Passkey。
    DB::table("passkeys")->whereNotNull("admin_user_id")->delete();
    Schema::table("passkeys", function (Blueprint $table): void {
      $table->dropConstrainedForeignId("admin_user_id");
      $table->unsignedBigInteger("user_id")->nullable(false)->change();
    });
    Schema::table("admin_users", function (Blueprint $table): void {
      $table->dropUnique(["passkey_user_handle"]);
      $table->dropColumn([
        "otp_secret",
        "otp_recovery_codes",
        "otp_confirmed_at",
        "otp_last_counter",
        "passkey_user_handle",
        "avatar_disk",
        "avatar_path",
      ]);
    });
  }
};
