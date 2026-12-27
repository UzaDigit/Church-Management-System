<?php

namespace App\Services;

use App\Models\Contribution;
use App\Models\Fund;
use App\Models\Setting;
use App\Models\User;

/** The one-time gift that opens a member's full calling result. No amount set means it is open to everyone. */
class CallingGift
{
    public const PURPOSE = 'calling';

    /** @return array{amount: int, fund_id: ?int, how: string} */
    public function setting(): array { return Setting::read('calling', ['amount' => 0, 'fund_id' => null, 'how' => '']); }

    /** An amount counts only while its fund still takes contributions, so nobody is stopped by a gift they cannot give. */
    public function amount(): int
    {
        $s = $this->setting();

        return $s['amount'] > 0 && Fund::whereKey($s['fund_id'])->where('is_open', true)->exists() ? (int) $s['amount'] : 0;
    }

    public function opened(User $user): bool
    {
        return $user->isAdmin() || $user->calling_open || $this->amount() === 0 || $this->given($user, 'confirmed');
    }

    public function given(User $user, string $status): bool
    {
        return Contribution::where('user_id', $user->id)->where('purpose', self::PURPOSE)->where('status', $status)->exists();
    }
}
