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
        Schema::table('user_account_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('user_account_settings', 'is_demo')) {
                $table->boolean('is_demo')->default(false)->after('user_id');
            }

            // MySQL may use the composite unique index to support the user_id
            // foreign key. Keep a standalone index before replacing that key.
            if (! Schema::hasIndex('user_account_settings', 'user_account_settings_user_id_index')) {
                $table->index('user_id', 'user_account_settings_user_id_index');
            }
            
            // Drop old unique constraint
            if (Schema::hasIndex('user_account_settings', 'user_account_settings_user_id_key_unique')) {
                $table->dropUnique('user_account_settings_user_id_key_unique');
            }
            
            // Add new unique constraint with is_demo
            if (! Schema::hasIndex('user_account_settings', 'user_account_settings_user_id_key_is_demo_unique')) {
                $table->unique(['user_id', 'key', 'is_demo']);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_account_settings', function (Blueprint $table) {
            // Drop new unique constraint
            if (Schema::hasIndex('user_account_settings', 'user_account_settings_user_id_key_is_demo_unique')) {
                $table->dropUnique('user_account_settings_user_id_key_is_demo_unique');
            }
            
            // Restore old unique constraint
            if (! Schema::hasIndex('user_account_settings', 'user_account_settings_user_id_key_unique')) {
                $table->unique(['user_id', 'key']);
            }

            // The foreign key can use the restored composite index again.
            if (Schema::hasIndex('user_account_settings', 'user_account_settings_user_id_index')) {
                $table->dropIndex('user_account_settings_user_id_index');
            }
            
            if (Schema::hasColumn('user_account_settings', 'is_demo')) {
                $table->dropColumn('is_demo');
            }
        });
    }
};
