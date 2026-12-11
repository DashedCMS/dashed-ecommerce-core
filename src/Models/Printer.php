<?php

declare(strict_types=1);

namespace Dashed\DashedEcommerceCore\Models;

use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Model;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Enums\PrinterType;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Dashed\DashedEcommerceCore\Enums\PrintJobStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Dashed\DashedEcommerceCore\Database\Factories\PrinterFactory;

class Printer extends Model
{
    use HasApiTokens;
    use HasFactory;

    protected $table = 'dashed__printers';

    protected $guarded = [];

    protected $casts = [
        'type' => PrinterType::class,
        'is_active' => 'bool',
        'max_retries' => 'int',
        'last_ping_at' => 'datetime',
        'plain_token' => 'encrypted',
        'cups_printers' => 'array',
        'pairing_expires_at' => 'datetime',
        'paired_at' => 'datetime',
    ];

    protected $hidden = [
        'plain_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $printer): void {
            if (! $printer->ulid) {
                $printer->ulid = (string) Str::ulid();
            }
        });

        static::deleting(function (self $printer): void {
            $printer->tokens()->delete();
        });
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public function pendingJobsCount(): int
    {
        return $this->printJobs()->where('status', PrintJobStatus::Pending->value)->count();
    }

    public function isOnline(): bool
    {
        if (! $this->last_ping_at) {
            return false;
        }

        $threshold = (int) Customsetting::get('print_queue.health_check_threshold_seconds', \Dashed\DashedCore\Classes\Sites::getFirstSite()['id'], '60');

        return $this->last_ping_at->gte(now()->subSeconds($threshold));
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Is er een leesbaar koppel-token? `plain_token` is encrypted-cast; een rij
     * die ooit met een ander APP_KEY of nog onversleuteld is gepaird, gooit bij
     * het decrypten een DecryptException. Dat mag de /printers-lijst in de app
     * niet laten crashen (het CMS raakt het token niet aan, de app wel via
     * `is_paired`), dus vangen we het af en behandelen zo'n rij als niet-gepaird.
     */
    public function isPaired(): bool
    {
        try {
            return (bool) $this->plain_token;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Veilig het type lezen. Een onbekende waarde in de kolom zou bij de
     * enum-cast een ValueError gooien en de hele lijst meenemen; dan liever null.
     */
    public function safeType(): ?PrinterType
    {
        $raw = $this->getRawOriginal('type');

        return $raw !== null ? PrinterType::tryFrom((string) $raw) : null;
    }

    /**
     * Is er een actieve printer van dit type (of "beide")? De ENE plek voor
     * deze determinatie — gedeeld door `OrderController::print()`/
     * `printDocuments()` (via `activePrinterForType()`) en de
     * `print_label`/`print_packing_slip`/`print_invoice`-automatiseringshandlers
     * in `MobileOrderActions`, zodat een automatiseringsregel nooit een
     * `PrintJob` wegzet die door geen enkele printer-worker geclaimd kan
     * worden (een pending job die voor altijd blijft hangen).
     */
    public static function hasActiveForType(PrinterType $type): bool
    {
        return self::active()
            ->whereIn('type', [$type->value, PrinterType::Both->value])
            ->exists();
    }

    protected static function newFactory(): PrinterFactory
    {
        return new PrinterFactory();
    }
}
