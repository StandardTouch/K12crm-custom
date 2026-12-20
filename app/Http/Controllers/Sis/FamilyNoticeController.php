<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\NoticeDelivery;
use Illuminate\Http\Request;

/** Parent side of notices: record that a family has read a notice on the portal. */
class FamilyNoticeController extends Controller
{
    public function read(Request $request)
    {
        $guardian = $request->user('parent');
        $delivery = NoticeDelivery::where('guardian_id', $guardian->id)->where('channel', 'portal')->findOrFail($request->route('delivery'));
        $delivery->forceFill(['read_at' => $delivery->read_at ?? now()])->save();

        return back();
    }
}
