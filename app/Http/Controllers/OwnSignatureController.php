<?php

namespace App\Http\Controllers;

use App\Models\OwnSignature;
use Illuminate\Http\Request;

/** One's own kept signature: to look at before using it, and to delete. It is kept while signing (Controller::signature). */
class OwnSignatureController extends Controller
{
    public function show(Request $request)
    {
        $own = OwnSignature::where('user_id', $request->user()->id)->first();

        return response()->json(['image' => $own ? 'data:image/png;base64,'.$own->image : null, 'kept' => $own?->updated_at->toDateString()])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request)
    {
        OwnSignature::where('user_id', $request->user()->id)->delete();

        return $this->done(__('Removed'));
    }
}
