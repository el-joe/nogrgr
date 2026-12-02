<?php

namespace App\Modules\Ai\Models;

use App\Modules\Localization\Models\Country;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A retailer the AI price finder may cite for one country (central, admin-managed).
 *
 * @property int $id
 * @property int $country_id
 * @property string $name
 * @property string $domain host without scheme / www, e.g. "noon.com"
 * @property bool $is_active
 * @property-read Country $country
 */
class TrustedRetailer extends Model
{
    use CentralConnection;

    protected $table = 'ai_trusted_retailers';

    /**
     * @var list<string>
     */
    protected $fillable = ['country_id', 'name', 'domain', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['country_id' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
