<?php

namespace App\Http\Controllers\Api\Play;

use App\Http\Controllers\Controller;
use App\Http\Resources\Earn\DonateResource;
use App\Http\Resources\Play\FriendshipResource;
use App\Http\Resources\PublicUserResource;
use App\Http\Resources\Shared\AdvertResource;
use App\Models\Advert;
use App\Models\Donate;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class NewsfeedController extends Controller
{
    /**
     * Get newsfeed data (excluding activities - use ActivityController for activities).
     */
    public function index()
    {
        $authFriends = auth()->user()->getFriends()->pluck('id')->toArray();

        // ส่งออกด้วย PublicUserResource ซึ่งไม่มีตัวนับการ์ด — withCardCounts() จึงเป็นงานเปล่า
        $peopleMayKnow = User::where('id', '!=', Auth::id())
            ->whereNotIn('id', $authFriends)
            ->inRandomOrder()
            ->limit(15)
            ->get();

        $pendingFriends = auth()->user()->getFriendRequests();

        return response()->json([
            'peopleMayKnow' => PublicUserResource::collection($peopleMayKnow),
            'pendingFriends' => FriendshipResource::collection($pendingFriends),
            'donates' => DonateResource::collection(Donate::with('donor')->where('status', 1)->orderBy('remaining_points', 'DESC')->latest()->paginate(5)),
            'advertises' => AdvertResource::collection(Advert::where('status', 1)->where('remaining_views', '>', 0)->where(fn ($q) => $q->whereNull('scope_type')->orWhere('scope_type', 'public'))->orderBy('remaining_views', 'DESC')->latest()->paginate(5)),
        ]);
    }
}
