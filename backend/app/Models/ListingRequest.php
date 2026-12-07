<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'listing_id',
    'requester_id',
    'message',
    'status',
    'seller_phone',
    'campus_location_id',
    'seller_message',
    'meeting_at',
    'confirmation',
    'source_listing_id',
    'intent',
    'state_version',
    'terms_snapshot',
    'create_key',
    'rejection_reason',
    'completed_at',
])]
class ListingRequest extends Model
{
    public const BROWSE = 'browse_request';

    public const MATCHED_REQUEST = 'matched_request';

    public const MATCHED_OFFER = 'matched_offer';

    public const ACTIVE_STATUSES = ['pending', 'accepted'];

    protected $attributes = ['intent' => self::BROWSE, 'state_version' => 1];

    protected function casts(): array
    {
        return [
            'meeting_at' => 'datetime',
            'confirmation' => 'boolean',
            'terms_snapshot' => 'array',
            'state_version' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /** Target listing associated with this request. */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(
            MarketplaceListing::class,
            'listing_id'
        );
    }

    /** Account that initiated the request or offer. */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'requester_id'
        );
    }

    public function sourceListing(): BelongsTo
    {
        return $this->belongsTo(MarketplaceListing::class, 'source_listing_id');
    }

    public function scopeBrowse(Builder $query): void
    {
        $query->where('intent', self::BROWSE);
    }

    public function scopeTouching(Builder $query, array $listingIds): void
    {
        $query->where(function (Builder $incident) use ($listingIds): void {
            $incident->whereIn('listing_id', $listingIds)->orWhereIn('source_listing_id', $listingIds);
        });
    }

    public function isMatched(): bool
    {
        return $this->intent !== self::BROWSE;
    }

    public function buyerId(): int
    {
        return $this->intent === self::MATCHED_OFFER ? (int) $this->listing->user_id : (int) $this->requester_id;
    }

    public function providerId(): int
    {
        return $this->intent === self::MATCHED_OFFER ? (int) $this->requester_id : (int) $this->listing->user_id;
    }

    /** Campus meeting location. */
    public function campusLocation(): BelongsTo
    {
        return $this->belongsTo(
            CampusLocation::class,
            'campus_location_id'
        );
    }
}
