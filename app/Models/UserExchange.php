<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Carbon\Carbon;

class UserExchange extends Model
{
    use HasFactory;

    protected $table = 'user_exchanges';

    protected $fillable = [
        'user_id',
        'dex_credentials',
        'exchange_name',
        'maker_fee',
        'taker_fee',
        'api_key',
        'api_secret',
        'api_passphrase',
        'demo_api_key',
        'demo_api_secret',
        'demo_api_passphrase',
        'is_demo_active',
        'is_active',
        'is_default',
        'status',
        'activation_requested_at',
        'activated_at',
        'activated_by',
        'deactivated_at',
        'deactivated_by',
        'admin_notes',
        'user_reason',
        'validation_results',
        'last_validation_at',
        'spot_access',
        'futures_access',
        'ip_access',
        'validation_message',
        'demo_validation_results',
        'demo_last_validation_at',
        'demo_spot_access',
        'demo_futures_access',
        'demo_ip_access',
        'demo_validation_message',
    ];

    protected $casts = [
        'dex_credentials' => 'encrypted:array',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'is_demo_active' => 'boolean',
        'activation_requested_at' => 'datetime',
        'activated_at' => 'datetime',
        'deactivated_at' => 'datetime',
        'last_validation_at' => 'datetime',
        'validation_results' => 'array',
        'spot_access' => 'boolean',
        'futures_access' => 'boolean',
        'ip_access' => 'boolean',
        'demo_last_validation_at' => 'datetime',
        'demo_validation_results' => 'array',
        'demo_spot_access' => 'boolean',
        'demo_futures_access' => 'boolean',
        'demo_ip_access' => 'boolean',
        'demo_validation_message' => 'string',
    ];

    /**
     * Get is_demo_active attribute.
     * Force false for investors.
     */
    public function getIsDemoActiveAttribute($value)
    {
        if (!$this->supportsDemo()) {
            return false;
        }
        if (auth()->check() && auth()->user()->isInvestor()) {
            return false;
        }
        if ($this->hasDemoCredentials() && !$this->hasRealCredentials()) {
            return true;
        }
        if ($this->hasRealCredentials() && !$this->hasDemoCredentials()) {
            return false;
        }
        return (bool) $value;
    }

    protected $hidden = [
        'dex_credentials',
        'api_key',
        'api_secret',
        'api_passphrase',
        'demo_api_key',
        'demo_api_secret',
        'demo_api_passphrase',
    ];

    // Exchange configurations
    public static $exchanges = [
        'lighter' => [
            'name' => 'Lighter', 'display_name' => 'Lighter', 'short_name' => 'Lighter', 'color' => '#2463eb', 'color_rgb' => '36, 99, 235',
            'logo' => '/images/exchanges/default.png', 'api_url' => 'https://mainnet.zklighter.elliot.ai', 'website' => 'https://lighter.xyz',
            'docs_url' => 'https://docs.lighter.xyz', 'supported_features' => [], 'api_rate_limit' => 60, 'min_order_size' => 0,
            'supported_symbols' => [], 'demo_supported' => false, 'description' => 'Lighter decentralized exchange',
        ],
        'aster' => [
            'name' => 'Aster', 'display_name' => 'Aster', 'short_name' => 'Aster', 'color' => '#7557d5', 'color_rgb' => '117, 87, 213',
            'logo' => '/images/exchanges/default.png', 'api_url' => 'https://fapi.asterdex.com', 'website' => 'https://www.asterdex.com',
            'docs_url' => 'https://github.com/asterdex/api-docs', 'supported_features' => [], 'api_rate_limit' => 60, 'min_order_size' => 0,
            'supported_symbols' => [], 'demo_supported' => false, 'description' => 'Aster decentralized exchange',
        ],
        'bybit' => [
            'name' => 'Bybit',
            'display_name' => 'Bybit Exchange',
            'short_name' => 'Bybit',
            'color' => '#f7931a',
            'color_rgb' => '247, 147, 26',
            'logo' => '/images/exchanges/bybit.png',
            'api_url' => 'https://api.bybit.com',
            'website' => 'https://www.bybit.com',
            'docs_url' => 'https://bybit-exchange.github.io/docs',
            'supported_features' => ['spot', 'futures', 'options'],
            'api_rate_limit' => 120, // requests per minute
            'min_order_size' => 0.001,
            'supported_symbols' => ['BTCUSDT', 'ETHUSDT', 'ADAUSDT', 'DOTUSDT'],
            'description' => 'Global cryptocurrency exchange with advanced trading features',
        ],
        'binance' => [
            'name' => 'Binance',
            'display_name' => 'Binance Exchange',
            'short_name' => 'Binance',
            'color' => '#f0b90b',
            'color_rgb' => '240, 185, 11',
            'logo' => '/images/exchanges/binance.png',
            'api_url' => 'https://api.binance.com',
            'website' => 'https://www.binance.com',
            'docs_url' => 'https://binance-docs.github.io/apidocs',
            'supported_features' => ['spot', 'futures', 'margin'],
            'api_rate_limit' => 100, // requests per minute
            'min_order_size' => 0.001,
            'supported_symbols' => ['BTCUSDT', 'ETHUSDT', 'BNBUSDT', 'ADAUSDT'],
            'description' => 'Leading global cryptocurrency exchange with high liquidity',
        ],
        'bingx' => [
            'name' => 'BingX',
            'display_name' => 'BingX Exchange',
            'short_name' => 'BingX',
            'color' => '#00d4aa',
            'color_rgb' => '0, 212, 170',
            'logo' => '/images/exchanges/bingx.png',
            'api_url' => 'https://open-api.bingx.com',
            'website' => 'https://bingx.com',
            'docs_url' => 'https://bingx-api.github.io/docs',
            'supported_features' => ['spot', 'futures'],
            'api_rate_limit' => 80, // requests per minute
            'min_order_size' => 0.001,
            'supported_symbols' => ['BTCUSDT', 'ETHUSDT', 'BINGUSDT'],
            'description' => 'Advanced cryptocurrency trading platform with copy trading features',
        ],
        'lbank' => [
            'name' => 'LBank',
            'display_name' => 'LBank Exchange',
            'short_name' => 'LBank',
            'color' => '#f2a900',
            'color_rgb' => '242, 169, 0',
            'logo' => '/logos/lbank-logo.svg',
            'api_url' => 'https://openapi.lbank.com',
            'website' => 'https://www.lbank.com',
            'docs_url' => 'https://www.lbank.com/apidocs/',
            'supported_features' => ['spot', 'futures', 'order_history', 'positions', 'stop_loss', 'take_profit'],
            'api_rate_limit' => 600,
            'min_order_size' => 0.00000001,
            'supported_symbols' => [],
            'demo_supported' => false,
            'description' => 'Spot and perpetual futures through LBank OpenAPI V3',
        ],
        'weex' => [
            'name' => 'WEEX',
            'display_name' => 'WEEX Exchange',
            'short_name' => 'WEEX',
            'color' => '#182b58',
            'color_rgb' => '24, 43, 88',
            'logo' => '/logos/weex-logo.svg',
            'api_url' => 'https://api-contract.weex.com',
            'website' => 'https://www.weex.com',
            'docs_url' => 'https://www.weex.com/api-doc/',
            'supported_features' => ['spot', 'futures', 'order_history', 'positions', 'stop_loss', 'take_profit'],
            'api_rate_limit' => 300,
            'min_order_size' => 0.00000001,
            'demo_supported' => true,
            'description' => 'WEEX Spot and Futures API V3',
        ],
    ];

    /**
     * Relationships
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function activatedBy()
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function deactivatedBy()
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function spotOrders()
    {
        return $this->hasMany(SpotOrder::class);
    }

    public function trades()
    {
        return $this->hasMany(Trade::class);
    }

    /**
     * Mutators and Accessors
     */
    public function setApiKeyAttribute($value)
    {
        $this->attributes['api_key'] = Crypt::encryptString($value);
    }

    public function getApiKeyAttribute($value)
    {
        try {
            return Crypt::decryptString($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function setApiSecretAttribute($value)
    {
        $this->attributes['api_secret'] = Crypt::encryptString($value);
    }

    public function getApiSecretAttribute($value)
    {
        try {
            return Crypt::decryptString($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function setApiPassphraseAttribute($value)
    {
        $this->attributes['api_passphrase'] = $value !== null && $value !== '' ? Crypt::encryptString($value) : null;
    }

    public function getApiPassphraseAttribute($value)
    {
        if ($value === null || $value === '') return null;
        try {
            return Crypt::decryptString($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function setDemoApiKeyAttribute($value)
    {
        $this->attributes['demo_api_key'] = $value ? Crypt::encryptString($value) : null;
    }

    public function getDemoApiKeyAttribute($value)
    {
        if (!$value) return null;
        try {
            return Crypt::decryptString($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function setDemoApiSecretAttribute($value)
    {
        $this->attributes['demo_api_secret'] = $value ? Crypt::encryptString($value) : null;
    }

    public function getDemoApiSecretAttribute($value)
    {
        if (!$value) return null;
        try {
            return Crypt::decryptString($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function setDemoApiPassphraseAttribute($value)
    {
        $this->attributes['demo_api_passphrase'] = $value !== null && $value !== '' ? Crypt::encryptString($value) : null;
    }

    public function getDemoApiPassphraseAttribute($value)
    {
        if ($value === null || $value === '') return null;
        try {
            return Crypt::decryptString($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function getMaskedApiKeyAttribute()
    {
        $key = $this->getApiKeyAttribute($this->attributes['api_key']);
        if (!$key) return 'N/A';

        return substr($key, 0, 8) . '...' . substr($key, -4);
    }

    public function getExchangeConfigAttribute()
    {
        return self::$exchanges[$this->exchange_name] ?? null;
    }

    public function getExchangeDisplayNameAttribute()
    {
        return $this->exchange_config['name'] ?? ucfirst($this->exchange_name);
    }

    public function getExchangeColorAttribute()
    {
        return $this->exchange_config['color'] ?? '#007bff';
    }

    public function getExchangeColorRgbAttribute()
    {
        return $this->exchange_config['color_rgb'] ?? '0, 123, 255';
    }

    public function getExchangeLogoAttribute()
    {
        return $this->exchange_config['logo'] ?? '/images/exchanges/default.png';
    }

    public function getApiUrlAttribute()
    {
        return $this->exchange_config['api_url'] ?? '';
    }

    public function getExchangeWebsiteAttribute()
    {
        return $this->exchange_config['website'] ?? '';
    }

    public function getExchangeDocsUrlAttribute()
    {
        return $this->exchange_config['docs_url'] ?? '';
    }

    public function getExchangeDescriptionAttribute()
    {
        return $this->exchange_config['description'] ?? '';
    }

    public function getExchangeSupportedFeaturesAttribute()
    {
        return $this->exchange_config['supported_features'] ?? [];
    }

    public function getExchangeApiRateLimitAttribute()
    {
        return $this->exchange_config['api_rate_limit'] ?? 60;
    }

    public function getExchangeMinOrderSizeAttribute()
    {
        return $this->exchange_config['min_order_size'] ?? 0.001;
    }

    public function getExchangeSupportedSymbolsAttribute()
    {
        return $this->exchange_config['supported_symbols'] ?? [];
    }

    /**
     * Scopes
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeForUser($query, $userId)
    {
        $user = User::find($userId);
        if ($user && $user->isInvestor()) {
            $userId = $user->parent_id;
        }
        return $query->where('user_id', $userId);
    }

    public function scopeByExchange($query, $exchangeName)
    {
        return $query->where('exchange_name', $exchangeName);
    }

    /**
     * Methods
     */
    public function activate($adminId, $notes = null, bool $makeDefault = true)
    {
        // If this is being set as default, unset other defaults for this user
        if ($this->is_default) {
            self::where('user_id', $this->user_id)
                ->where('id', '!=', $this->id)
                ->update(['is_default' => false]);
        }

        // If this is the user's first exchange, make it default
        if ($makeDefault && !self::where('user_id', $this->user_id)->where('is_active', true)->exists()) {
            $this->is_default = true;
        }

        return $this->update([
            'is_active' => true,
            'status' => 'approved',
            'activated_at' => now(),
            'activated_by' => $adminId,
            'admin_notes' => $notes,
        ]);
    }

    public function deactivate($adminId, $notes = null)
    {
        $wasDefault = $this->is_default;

        $result = $this->update([
            'is_active' => false,
            'is_default' => false,
            'status' => 'deactivated',
            'deactivated_at' => now(),
            'deactivated_by' => $adminId,
            'admin_notes' => $notes,
        ]);

        // If this was the default exchange, set another active exchange as default
        if ($wasDefault) {
            $nextExchange = self::where('user_id', $this->user_id)
                ->where('is_active', true)
                ->where('id', '!=', $this->id)
                ->first();

            if ($nextExchange) {
                $nextExchange->update(['is_default' => true]);
                
                // Switch new default exchange to hedge mode
                try {
                    $exchangeService = \App\Services\Exchanges\ExchangeFactory::createForUserExchange($nextExchange);
                    $exchangeService->switchPositionMode(true, $nextExchange->user?->selected_market ?? null);
                    // Duplicate info log removed; controller-level logging covers this state change
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::warning('Failed to activate hedge mode for new default exchange during deactivation', [
                        'user_id' => $this->user_id,
                        'new_default_exchange_id' => $nextExchange->id,
                        'new_default_exchange_name' => $nextExchange->exchange_name,
                        'deactivated_exchange_id' => $this->id,
                        'error' => $e->getMessage()
                    ]);
                    // Continue even if hedge mode fails
                }
            }
        }

        return $result;
    }

    public function makeDefault()
    {
        if (!$this->is_active) {
            return false;
        }

        // Unset other defaults for this user
        self::withoutGlobalScope('available')->where('user_id', $this->user_id)
            ->where('id', '!=', $this->id)
            ->update(['is_default' => false]);

        return $this->update(['is_default' => true]);
    }

    public function requestActivation($reason = null)
    {
        return $this->update([
            'status' => 'pending',
            'activation_requested_at' => now(),
            'user_reason' => $reason,
        ]);
    }

    public function reject($adminId, $notes = null)
    {
        return $this->update([
            'status' => 'rejected',
            'admin_notes' => $notes,
            'activated_by' => $adminId,
            'activated_at' => now(),
        ]);
    }

    /**
     * Static Methods
     */
    public static function getAvailableExchanges()
    {
        $disabled = \Illuminate\Support\Facades\DB::table('disabled_exchanges')->pluck('name')->map(fn ($name) => str_starts_with($name, 'dex:') ? substr($name, 4) : $name)->all();
        return array_diff_key(self::$exchanges, array_flip($disabled));
    }

    protected static function booted(): void
    {
        static::addGlobalScope('available', fn ($query) => ExchangeAvailability::visible($query));
        static::saving(function ($account) {
            if (($account->isDirty('exchange_name') || ($account->isDirty('is_active') && $account->is_active)
                || ($account->isDirty('is_default') && $account->is_default)) && !ExchangeAvailability::enabled($account->exchange_name)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['exchange_name' => 'این صرافی غیرفعال است.']);
            }
        });
    }

    public static function createExchangeRequest($userId, $exchangeName, $apiKey, $apiSecret, $reason = null, $demoApiKey = null, $demoApiSecret = null, $apiPassphrase = null, $demoApiPassphrase = null)
    {
        return self::create([
            'user_id' => $userId,
            'exchange_name' => $exchangeName,
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
            'api_passphrase' => $apiPassphrase,
            'demo_api_key' => $demoApiKey,
            'demo_api_secret' => $demoApiSecret,
            'demo_api_passphrase' => $demoApiPassphrase,
            'status' => 'pending',
            'activation_requested_at' => now(),
            'user_reason' => $reason,
        ]);
    }

    /**
     * Update validation results for this exchange
     */
    public function updateValidationResults(array $validationData, bool $isDemo = false)
    {
        $spotAccess = $validationData['spot']['success'] ?? null;
        $futuresAccess = $validationData['futures']['success'] ?? null;
        $ipAccess = $validationData['ip']['success'] ?? null;

        // Special handling for Bybit UNIFIED accounts
        // If either spot or futures validation succeeds for Bybit, both should be marked as successful
        // since UNIFIED account provides access to both spot and futures trading
        if ($this->exchange_name === 'bybit') {
            // Check if either validation indicates UNIFIED account access
            $hasUnifiedAccess = false;

            // Check spot validation for UNIFIED account indicators
            if (isset($validationData['spot']['details']['account_type']) &&
                $validationData['spot']['details']['account_type'] === 'UNIFIED') {
                $hasUnifiedAccess = true;
            }

            // Check futures validation for UNIFIED account indicators
            if (isset($validationData['futures']['details']['account_type']) &&
                $validationData['futures']['details']['account_type'] === 'UNIFIED') {
                $hasUnifiedAccess = true;
            }

            // Check for successful spot access (which indicates UNIFIED access)
            if ($spotAccess === true) {
                $hasUnifiedAccess = true;
            }

            // Check for successful futures access (which indicates UNIFIED access)
            if ($futuresAccess === true) {
                $hasUnifiedAccess = true;
            }

            // If UNIFIED access is detected, set both spot and futures to true
            if ($hasUnifiedAccess) {
                $spotAccess = true;
                $futuresAccess = true;
            }
        }

        if ($isDemo) {
            return $this->update([
                'demo_validation_results' => $validationData,
                'demo_last_validation_at' => now(),
                'demo_spot_access' => $spotAccess,
                'demo_futures_access' => $futuresAccess,
                'demo_ip_access' => $ipAccess,
                'demo_validation_message' => $this->generateValidationMessage($validationData),
            ]);
        }

        return $this->update([
            'validation_results' => $validationData,
            'last_validation_at' => now(),
            'spot_access' => $spotAccess,
            'futures_access' => $futuresAccess,
            'ip_access' => $ipAccess,
            'validation_message' => $this->generateValidationMessage($validationData),
        ]);
    }

    /**
     * Generate a human-readable validation message
     */
    private function generateValidationMessage(array $validationData)
    {
        $messages = [];

        if (!($validationData['ip']['success'] ?? true)) {
            $messages[] = 'آدرس IP مسدود است';
        }

        if (!($validationData['spot']['success'] ?? true)) {
            if (($validationData['spot']['details']['error_type'] ?? '') === 'not_supported') {
                $messages[] = 'معاملات اسپات پشتیبانی نمی‌شود';
            } else {
                $messages[] = 'دسترسی به معاملات اسپات ندارد';
            }
        }

        if (!($validationData['futures']['success'] ?? true)) {
            if (($validationData['futures']['details']['error_type'] ?? '') === 'not_supported') {
                $messages[] = 'معاملات آتی پشتیبانی نمی‌شود';
            } else {
                $messages[] = 'دسترسی به معاملات آتی ندارد';
            }
        }

        if (empty($messages)) {
            return 'تمام دسترسی‌ها تأیید شده';
        }

        return implode(' | ', $messages);
    }

    /**
     * Check if validation results are recent (within last 24 hours)
     */
    public function hasRecentValidation(?bool $isDemo = null)
    {
        $accessState = $this->getAccessState($isDemo);
        $last = $accessState['last_validation_at'];

        return $last && $last->isAfter(now()->subHours(24));
    }

    /**
     * Get validation status summary (returns string for view compatibility)
     */
    public function getValidationSummary(?bool $isDemo = null)
    {
        $accessState = $this->getAccessState($isDemo);

        if (!$accessState['last_validation_at']) {
            return 'هنوز اعتبارسنجی نشده';
        }

        if (!$accessState['ip_access']) {
            return 'آدرس IP مسدود';
        }

        $hasAnyAccess = $accessState['spot_access'] || $accessState['futures_access'];

        if (!$hasAnyAccess) {
            return 'هیچ دسترسی معاملاتی ندارد';
        }

        if ($accessState['spot_access'] && $accessState['futures_access']) {
            return 'دسترسی کامل';
        }

        $limitedType = $accessState['spot_access'] ? 'فقط اسپات' : 'فقط آتی';
        return "دسترسی محدود ({$limitedType})";
    }

    /**
     * Get detailed validation status with icon and class (for admin panel)
     */
    public function getValidationDetails(?bool $isDemo = null)
    {
        $accessState = $this->getAccessState($isDemo);

        if (!$accessState['last_validation_at']) {
            return [
                'status' => 'not_validated',
                'message' => 'هنوز اعتبارسنجی نشده',
                'icon' => '⚠️',
                'class' => 'warning'
            ];
        }

        if (!$accessState['ip_access']) {
            return [
                'status' => 'ip_blocked',
                'message' => 'آدرس IP مسدود',
                'icon' => '🚫',
                'class' => 'danger'
            ];
        }

        $hasAnyAccess = $accessState['spot_access'] || $accessState['futures_access'];

        if (!$hasAnyAccess) {
            return [
                'status' => 'no_access',
                'message' => 'هیچ دسترسی معاملاتی ندارد',
                'icon' => '❌',
                'class' => 'danger'
            ];
        }

        if ($accessState['spot_access'] && $accessState['futures_access']) {
            return [
                'status' => 'full_access',
                'message' => 'دسترسی کامل',
                'icon' => '✅',
                'class' => 'success'
            ];
        }

        $limitedType = $accessState['spot_access'] ? 'فقط اسپات' : 'فقط آتی';
        return [
            'status' => 'limited_access',
            'message' => "دسترسی محدود ({$limitedType})",
            'icon' => '⚠️',
            'class' => 'warning'
        ];
    }

    /**
     * Check if user can access spot trading
     */
    public function canAccessSpot(?bool $isDemo = null)
    {
        $accessState = $this->getAccessState($isDemo);
        return $this->is_active && $accessState['ip_access'] && $accessState['spot_access'];
    }

    /**
     * Check if user can access futures trading
     */
    public function canAccessFutures(?bool $isDemo = null)
    {
        $accessState = $this->getAccessState($isDemo);
        return $this->is_active && $accessState['ip_access'] && $accessState['futures_access'];
    }

    public function getAccessState(?bool $isDemo = null): array
    {
        $useDemo = $this->supportsDemo() && ($isDemo ?? (bool) $this->is_demo_active);

        if ($useDemo) {
            return [
                'is_demo' => true,
                'validation_results' => $this->demo_validation_results,
                'last_validation_at' => $this->demo_last_validation_at,
                'spot_access' => $this->demo_spot_access,
                'futures_access' => $this->demo_futures_access,
                'ip_access' => $this->demo_ip_access,
                'validation_message' => $this->demo_validation_message,
            ];
        }

        return [
            'is_demo' => false,
            'validation_results' => $this->validation_results,
            'last_validation_at' => $this->last_validation_at,
            'spot_access' => $this->spot_access,
            'futures_access' => $this->futures_access,
            'ip_access' => $this->ip_access,
            'validation_message' => $this->validation_message,
        ];
    }

    /**
     * Get current active API credentials (demo or real)
     */
    public function getCurrentApiCredentials()
    {
        if ($this->supportsDemo() && $this->is_demo_active) {
            return [
                'api_key' => $this->demo_api_key,
                'api_secret' => $this->demo_api_secret,
                'api_passphrase' => $this->demo_api_passphrase,
                'is_demo' => true
            ];
        }

        return [
            'api_key' => $this->api_key,
            'api_secret' => $this->api_secret,
            'api_passphrase' => $this->api_passphrase,
            'is_demo' => false
        ];
    }

    /**
     * Get specific API credentials (real or demo) regardless of is_demo_active setting
     */
    public function getApiCredentials(string $type = 'auto')
    {
        switch ($type) {
            case 'demo':
                if (!$this->supportsDemo()) {
                    throw new \Exception('Demo mode is not available for this exchange.');
                }
                if (!$this->hasDemoCredentials()) {
                    throw new \Exception('Demo credentials are not configured for this exchange.');
                }
                return [
                    'api_key' => $this->demo_api_key,
                    'api_secret' => $this->demo_api_secret,
                    'api_passphrase' => $this->demo_api_passphrase,
                    'is_demo' => true
                ];
                
            case 'real':
                if (!$this->hasRealCredentials()) {
                    throw new \Exception('Real credentials are not configured for this exchange.');
                }
                return [
                    'api_key' => $this->api_key,
                    'api_secret' => $this->api_secret,
                    'api_passphrase' => $this->api_passphrase,
                    'is_demo' => false
                ];
                
            case 'auto':
            default:
                return $this->getCurrentApiCredentials();
        }
    }

    /**
     * Check if demo credentials are available
     */
    public function hasDemoCredentials()
    {
        return !empty($this->demo_api_key) && !empty($this->demo_api_secret)
            && ($this->exchange_name !== 'weex' || !empty($this->demo_api_passphrase));
    }

    /**
     * Check if real credentials are available
     */
    public function hasRealCredentials()
    {
        if (in_array($this->exchange_name, ['lighter', 'aster'], true)) {
            return !empty($this->dex_credentials['private_key']);
        }
        return !empty($this->api_key) && !empty($this->api_secret)
            && ($this->exchange_name !== 'weex' || !empty($this->api_passphrase));
    }

    /**
     * Switch to demo mode
     */
    public function switchToDemo()
    {
        if (!$this->supportsDemo()) {
            throw new \Exception('Demo mode is not available for this exchange.');
        }

        if (!$this->hasDemoCredentials()) {
            throw new \Exception('Demo credentials are not configured for this exchange.');
        }
        
        $this->update(['is_demo_active' => true]);
    }

    /**
     * Switch to real mode
     */
    public function switchToReal()
    {
        if (!$this->hasRealCredentials()) {
            throw new \Exception('Real credentials are not configured for this exchange.');
        }
        
        $this->update(['is_demo_active' => false]);
    }

    public function supportsDemo(): bool
    {
        return (bool) (self::$exchanges[$this->exchange_name]['demo_supported'] ?? true);
    }
}
