<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rename the default Laravel name column to full_name.
        if (Schema::hasColumn('users', 'name') &&
            !Schema::hasColumn('users', 'full_name')) {
            Schema::table('users', function (Blueprint $table) {
                $table->renameColumn('name', 'full_name');
            });
        }

        // Add missing SmartFarm user columns.
        if (!Schema::hasColumn('users', 'mobile')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('mobile', 20)->after('full_name');
            });
        }

        if (!Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->enum('role', [
                    'farmer',
                    'extension_officer',
                    'admin'
                ])->default('farmer')->after('password');
            });
        }

        if (!Schema::hasColumn('users', 'district')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('district')->after('role');
            });
        }

        if (!Schema::hasColumn('users', 'province')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('province')->nullable()->after('district');
            });
        }

        if (!Schema::hasColumn('users', 'farm_name')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('farm_name')->nullable()->after('province');
            });
        }

        if (!Schema::hasColumn('users', 'profile_photo')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('profile_photo')->nullable()->after('farm_name');
            });
        }
    }

    public function down(): void
    {
        // Intentionally left empty to preserve existing user data.
    }
};

// use Illuminate\Database\Migrations\Migration;
// use Illuminate\Database\Schema\Blueprint;
// use Illuminate\Support\Facades\Schema;

// return new class extends Migration
// {
//     /**
//      * Run the migrations.
//      */
//     public function up(): void
//     {
//         Schema::table('users', function (Blueprint $table) {
//             //
//         });
//     }

//     /**
//      * Reverse the migrations.
//      */
//     public function down(): void
//     {
//         Schema::table('users', function (Blueprint $table) {
//             //
//         });
//     }
// };
