<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('media')->where('model_type', 'App\\Models\\Post')->exists()) {
            throw new RuntimeException('Run php artisan blog:purge-media before retiring the blog tables.');
        }

        Schema::dropIfExists('claps');
        Schema::dropIfExists('followers');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('categories');
    }

    public function down(): void
    {
        throw new RuntimeException('Blog retirement is irreversible. Restore a backup to recover legacy data and files.');
    }
};
