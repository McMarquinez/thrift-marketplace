<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A message sent from the storefront's Contact Us page. Admins read and
 * resolve them under Customers > Messages.
 */
class ContactMessage extends Model
{
    use CrudTrait;

    public const STATUS_NEW = 'new';
    public const STATUS_READ = 'read';
    public const STATUS_RESOLVED = 'resolved';

    public const STATUSES = [
        self::STATUS_NEW => 'New',
        self::STATUS_READ => 'Read',
        self::STATUS_RESOLVED => 'Resolved',
    ];

    public const TOPICS = [
        'order' => 'An order I placed',
        'product' => 'A product question',
        'delivery' => 'Delivery or pickup',
        'payment' => 'Payment',
        'other' => 'Something else',
    ];

    protected $fillable = [
        'user_id',
        'name',
        'email',
        'phone',
        'topic',
        'order_number',
        'message',
        'status',
        'admin_note',
        'read_at',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_NEW);
    }

    /** Messages this customer sent in the last 24 hours. */
    public static function sentInLastDayBy(User $user): int
    {
        return static::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>', now()->subDay())
            ->count();
    }

    /** When the oldest message in the 24-hour window drops out, freeing a slot. */
    public static function nextSlotFor(User $user): ?\Illuminate\Support\Carbon
    {
        $oldest = static::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>', now()->subDay())
            ->min('created_at');

        return $oldest ? \Illuminate\Support\Carbon::parse($oldest)->addDay() : null;
    }

    /** "today at 3:05 PM" / "tomorrow at 9:00 AM": when the customer can send again. */
    public static function nextSlotLabel(User $user): ?string
    {
        $next = static::nextSlotFor($user)?->ceilMinute()->timezone(config('app.timezone'));
        if ($next === null) {
            return null;
        }

        $day = $next->isToday() ? 'today' : ($next->isTomorrow() ? 'tomorrow' : $next->format('M j'));

        return $day.' at '.$next->format('g:i A');
    }

    /** Marks a new message as read the first time an admin opens it. */
    public function markRead(): void
    {
        if ($this->status === self::STATUS_NEW) {
            $this->forceFill(['status' => self::STATUS_READ, 'read_at' => now()])->save();
        }
    }

    public function topicLabel(): string
    {
        return self::TOPICS[$this->topic] ?? Str::headline((string) $this->topic);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? Str::headline((string) $this->status);
    }

    public function statusForAdmin(): string
    {
        $class = match ($this->status) {
            self::STATUS_NEW => 'bg-primary',
            self::STATUS_RESOLVED => 'bg-success',
            default => 'bg-secondary',
        };

        return '<span class="badge '.$class.' text-white">'.e($this->statusLabel()).'</span>';
    }

    public function senderForAdmin(): string
    {
        $html = '<strong>'.e($this->name).'</strong><br><span class="text-muted">'.e($this->email).'</span>';
        if ($this->user_id) {
            $html .= ' <span class="badge bg-secondary text-white" title="Sent while logged in">Account</span>';
        }

        return $html;
    }

    public function previewForAdmin(): string
    {
        return e(Str::limit(preg_replace('/\s+/', ' ', (string) $this->message), 90));
    }

    public function messageForAdmin(): string
    {
        return nl2br(e((string) $this->message));
    }

    /** mailto: link that opens a reply with the subject filled in. */
    public function replyLinkForAdmin(): string
    {
        $subject = rawurlencode('Re: your message to '.config('store.name', config('app.name')));

        return '<a class="btn btn-sm btn-primary" href="mailto:'.e($this->email).'?subject='.$subject.'"><i class="la la-reply"></i> Reply by email</a>';
    }
}
