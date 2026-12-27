<?php

namespace App\Models;

use App\Support\About;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What a member told KDTC about themselves. The questions are in config/about.php. */
class MemberDetail extends Model
{
    protected $guarded = [];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected function casts(): array { return ['needs' => 'array', 'free' => 'array', 'children' => 'integer']; }

    /** $need: the first questions must be answered. For someone under 18, a parent or guardian must be named. */
    public static function rules(bool $need): array
    {
        $rules = [];
        foreach (About::questions() as $key => $q) {
            if ($q['apart'] ?? $q['place'] ?? $q['off'] ?? false) {
                continue;
            }
            $first = $need && ($q['need'] ?? false) ? 'required' : 'nullable';
            if ($q['many'] ?? false) {
                $rules[$key] = $first.'|array';
                $rules[$key.'.*'] = ['distinct', Rule::in(array_keys($q['options']))];
            } elseif (isset($q['options'])) {
                $rules[$key] = [$first, Rule::in(array_keys($q['options']))];
            } else {
                $rules[$key] = isset($q['number']) ? "$first|integer|min:0|max:{$q['number']}" : "$first|string|max:{$q['max']}";
            }
        }

        foreach (['contact_name', 'contact_phone'] as $key) {
            $rules[$key] .= '|required_if:age_group,u18';
        }

        return $rules;
    }

    /** Where they live, below the region. Outside Tanzania it is the country and the town, and the street may stay empty. */
    public static function placeRules(): array
    {
        return ['district' => 'required|string|max:120', 'ward' => 'required|string|max:120', 'street' => 'nullable|required_unless:region,Nje ya Tanzania|string|max:120'];
    }

    /** Keeps only the questions of config/about.php from checked data. */
    public static function keep(int $userId, array $data): void
    {
        $data = array_intersect_key($data, config('about'));
        if (filled($data['contact_phone'] ?? null)) {
            $data['contact_phone'] = Phone::normalize($data['contact_phone']);
            Phone::valid($data['contact_phone']) || throw ValidationException::withMessages(['contact_phone' => __('Check the phone number.')]);
        }
        $row = static::updateOrCreate(['user_id' => $userId], $data);
        $row->touch();   // also when nothing changed: the member looked and it is still right
    }

    public function present(): array { return $this->only(array_keys(config('about'))) + ['on' => $this->updated_at->toDateString()]; }

    /** One answer in words, for files. */
    public function words(string $key, int $lang = 0): string
    {
        $options = About::questions()[$key]['options'] ?? null;

        return $options ? collect((array) $this->$key)->map(fn ($v) => $options[$v][$lang] ?? $v)->implode('; ') : (string) $this->$key;
    }
}
