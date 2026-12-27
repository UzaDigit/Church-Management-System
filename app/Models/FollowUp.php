<?php

namespace App\Models;

use App\Support\Choices;
use Illuminate\Database\Eloquent\Model;

class FollowUp extends Model
{
    protected $guarded = ['id'];

    public function user() { return $this->belongsTo(User::class); }

    /** Why, in words that say what to do. */
    public function why(string $lang): string
    {
        $sw = $lang === 'sw';
        $ready = $this->reason === 'salvation' ? $this->user->details()->value('saved_ready') : null;

        return match ($ready) {
            'yes' => $sw ? 'yuko tayari kuokoka' : 'is ready to be saved',
            'talk' => $sw ? 'anataka kuzungumza na mtu kuhusu wokovu' : 'wants to talk to someone about salvation',
            default => ($sw ? 'sababu: ' : 'reason: ').Choices::word('care', $this->reason, $lang),
        };
    }

    /** Tells the person it was given to, with the contact. Nobody else is sent the contact. */
    public function tellAssignee(): void
    {
        $this->assigned_to && Notice::send((int) $this->assigned_to, $this->words('en'), $this->words('sw'), 'care', 'care', self: true);
    }

    /** It was given to someone else: the contact leaves the notices of the one who had it. */
    public function takeBackFrom(?int $userId): void
    {
        if ($userId) {
            Notice::where('user_id', $userId)->where('page', 'care')->whereIn('text_en', [$this->words('en'), 'Please follow up a member: '.$this->user->name])->delete();
            Notice::send($userId, "{$this->user->name} will be followed up by someone else. Thank you.", "{$this->user->name} atafuatiliwa na mtu mwingine. Asante.", 'care', 'care', self: true);
        }
    }

    private function words(string $lang): string
    {
        return $lang === 'sw' ? "Tafadhali mfuatilie {$this->user->name}: {$this->why('sw')}. Simu: {$this->user->phone}" : "Please follow up {$this->user->name}: {$this->why('en')}. Phone: {$this->user->phone}";
    }

    public function assignee() { return $this->belongsTo(User::class, 'assigned_to'); }
}
