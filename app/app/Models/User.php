<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Get the stock picks for the user.
     */
    public function stockPicks(): HasMany
    {
        return $this->hasMany(StockPick::class);
    }

    /**
     * Get the active stock picks for the user.
     */
    public function activeStockPicks(): HasMany
    {
        return $this->hasMany(StockPick::class)->where('active', true);
    }

    /**
     * Get the trades for the user.
     */
    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class);
    }

    /**
     * Get the buy trades for the user.
     */
    public function buyTrades(): HasMany
    {
        return $this->hasMany(Trade::class)->where('side', 'buy');
    }

    /**
     * Get the sell trades for the user.
     */
    public function sellTrades(): HasMany
    {
        return $this->hasMany(Trade::class)->where('side', 'sell');
    }

    /**
     * Get the positions for the user.
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    /**
     * Get the active positions for the user.
     */
    public function activePositions(): HasMany
    {
        return $this->hasMany(Position::class)->where('quantity', '>', 0);
    }
}
