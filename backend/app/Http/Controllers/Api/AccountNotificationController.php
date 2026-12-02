<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountNotification;
use Illuminate\Http\Request;

class AccountNotificationController extends Controller
{
    public function index(Request $request)
    {
        $query = AccountNotification::where('user_id', $request->user()->id);
        return response()->json(['unread' => (clone $query)->whereNull('read_at')->count(),
            'items' => $query->latest('id')->limit(30)->get(['id', 'payload', 'created_at', 'read_at'])])
            ->header('Cache-Control', 'private, no-store');
    }
    public function read(Request $request, ?int $id = null)
    {
        $query = AccountNotification::where('user_id', $request->user()->id);
        if ($id !== null) abort_unless((clone $query)->whereKey($id)->exists(), 404);
        $query->when($id !== null, fn ($q) => $q->whereKey($id))->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['message' => 'Notifications marked as read.']);
    }
}
