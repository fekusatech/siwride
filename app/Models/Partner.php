<?php

namespace App\Models;

use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const TYPE_TRAVEL = 'travel';

    public const TYPE_GUIDE = 'guide';

    protected $fillable = [
        'application_version', 'submitted_at', 'requested_changes',
        'partner_account_id',
        'type',
        'name',
        'email',
        'phone',
        'password',
        'slug',
        'description',
        'image',
        'nik',
        'nik_image',
        'status',
        'approved_at',
        'contact_name', 'business_address', 'operating_city', 'nib', 'npwp',
        'nib_document', 'npwp_document', 'rejection_reason',
    ];

    protected $hidden = [
        'requested_changes', 'application_version', 'submitted_at',
        'partner_account_id',
        'password',
        'remember_token',
        'nik', 'nik_image', 'nib', 'npwp', 'nib_document', 'npwp_document',
        'contact_name', 'business_address', 'rejection_reason',
    ];

    protected $appends = [
        'image_url',
    ];

    protected function casts(): array
    {
        return [
            'application_version' => 'integer',
            'requested_changes' => 'array',
            'submitted_at' => 'datetime',
            'password' => 'hashed',
            'approved_at' => 'datetime',
        ];
    }

    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[+()\s.-]/', '', $phone);

        return str_starts_with($phone, '0') ? '62'.substr($phone, 1) : $phone;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(PartnerAccount::class, 'partner_account_id');
    }

    public function isAgencyApplication(): bool
    {
        return $this->type === self::TYPE_TRAVEL && $this->partner_account_id !== null;
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PartnerApplicationReview::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeType($query, ?string $type)
    {
        return $query->when($type, fn ($q) => $q->where('type', $type));
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function approve(): void
    {
        $this->update([
            'status' => self::STATUS_ACTIVE,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);
    }

    public function reject(?string $reason = null): void
    {
        $this->update([
            'status' => self::STATUS_REJECTED,
            'approved_at' => null,
            'rejection_reason' => $reason,
        ]);
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === self::TYPE_GUIDE ? 'Tour Guide' : 'Travel Partner';
    }

    public function getImageUrlAttribute(): string
    {
        if (empty($this->image)) {
            return asset('assets/images/services/tour-default.jpg');
        }

        if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://') || str_starts_with($this->image, '/')) {
            return $this->image;
        }

        if (str_starts_with($this->image, 'assets/')) {
            return asset($this->image);
        }

        return asset('storage/'.$this->image);
    }

    /**
     * Generate and persist a unique URL slug for public partner profiles.
     */
    public function ensureUniqueSlug(): string
    {
        if ($this->slug) {
            return $this->slug;
        }

        $base = Str::slug($this->name) ?: 'partner';
        $slug = $base;
        $counter = 2;

        while (static::where('slug', $slug)->whereKeyNot($this->getKey())->exists()) {
            $slug = $base.'-'.$counter++;
        }

        $this->update(['slug' => $slug]);

        return $slug;
    }
}
