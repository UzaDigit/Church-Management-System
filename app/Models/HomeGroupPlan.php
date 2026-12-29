<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Somewhere to meet, proposed by one of the group. The leader confirms the one that suits most. */
class HomeGroupPlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['chosen_at' => 'datetime']; }

    public function group() { return $this->belongsTo(HomeGroup::class, 'home_group_id'); }

    public function user() { return $this->belongsTo(User::class); }

    /** Those who said they can come. */
    public function people() { return $this->belongsToMany(User::class, 'home_group_plan_user'); }

    /** @return array{0: string, 1: string} in English and in Swahili */
    public function words(): array
    {
        $day = date('d/m/Y', strtotime($this->meets_on));

        return ["{$this->group->name}: $day, {$this->start_time}, {$this->place}", "{$this->group->name}: $day, saa {$this->start_time}, {$this->place}"];
    }
}
