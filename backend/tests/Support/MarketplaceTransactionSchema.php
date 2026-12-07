<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class MarketplaceTransactionSchema
{
    public static function legacy(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('student');
            $table->string('status')->default('active');
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('marketplace_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('marketplace_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('marketplace_categories')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('user_id')->constrained()->restrictOnDelete()->cascadeOnUpdate();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->enum('listing_type', ['sale', 'donation', 'wanted']);
            $table->decimal('price', 12, 2)->nullable();
            $table->enum('condition', ['new', 'like_new', 'good', 'fair', 'poor'])->nullable();
            $table->enum('status', ['pending', 'active', 'reserved', 'sold', 'closed', 'rejected'])->default('pending');
            $table->timestamps();
        });
        Schema::create('marketplace_listing_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('marketplace_listings')->restrictOnDelete();
            $table->string('cloudinary_public_id');
            $table->string('cloudinary_asset_id');
            $table->string('cloudinary_resource_type')->default('image');
            $table->string('cloudinary_delivery_type')->default('upload');
            $table->string('url')->nullable();
            $table->unsignedSmallInteger('sort_order');
            $table->unique(['listing_id', 'sort_order']);
            $table->timestamps();
        });
        Schema::create('campus_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('building')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('listing_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('marketplace_listings')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->text('message')->nullable();
            $table->enum('status', ['pending', 'accepted', 'rejected', 'cancelled'])->default('pending');
            $table->boolean('confirmation')->default(true);
            $table->string('rejection_reason')->nullable();
            $table->string('seller_phone', 30)->nullable();
            $table->text('seller_message')->nullable();
            $table->foreignId('campus_location_id')->nullable()->constrained('campus_locations')->nullOnDelete();
            $table->dateTime('meeting_at')->nullable();
            $table->unique(['listing_id', 'requester_id'], 'uq_listing_requests_listing_requester');
            $table->index(['listing_id', 'status'], 'idx_listing_requests_listing_status');
            $table->index(['requester_id', 'status'], 'idx_listing_requests_requester_status');
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    public static function migrations(): array
    {
        return [
            require database_path('migrations/2026_12_03_081445_expand_marketplace_transaction_schema.php'),
            require database_path('migrations/2026_12_03_081446_migrate_legacy_marketplace_reservations.php'),
        ];
    }

    public static function expandAndBackfill(): void
    {
        foreach (self::migrations() as $migration) {
            $migration->up();
        }
    }
}
