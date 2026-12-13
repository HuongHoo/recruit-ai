<?php

namespace App\Http\Controllers;

use App\Models\CommunityPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Toggles the signed-in member's like on a post and keeps likes_count in sync.
 */
class CommunityLikeController extends Controller
{
    public function __invoke(Request $request, CommunityPost $post): JsonResponse
    {
        abort_unless($post->isVisibleTo($request->user()), 404);
        Gate::authorize('interact', $post);

        [$liked, $likesCount] = DB::transaction(function () use ($request, $post): array {
            $locked = CommunityPost::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();
            $changes = $locked->likes()->toggle($request->user()->id);
            $locked->likes_count = $locked->likes()->count();
            CommunityPost::withoutTimestamps(fn () => $locked->save()); // updated_at = last edit by the author

            return [$changes['attached'] !== [], $locked->likes_count];
        });

        return response()->json(['liked' => $liked, 'likes_count' => $likesCount]);
    }
}
