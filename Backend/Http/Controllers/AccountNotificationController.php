<?php

namespace App\Http\Controllers;

use App\Models\AccountNotification;
use App\Models\PpiDirectorNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Ang inbox endpoint ng account review — list at mark-as-read ng notifications.
 *
 * Para saan: para may visibility ang staff sa request/approval updates nila.
 */
class AccountNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $this->owned($request);
        $items = (clone $query)->latest('created_at')->latest('id')->limit(20)->get()->map(fn (AccountNotification $notification) => [
            'id' => $notification->id, 'title' => $notification->title(), 'message' => $notification->message(),
            'url' => $notification->destination(), 'read_url' => route('account.notifications.read', $notification->id, absolute: false),
            'time' => $notification->created_at->timezone('Asia/Manila')->format('M j, Y, g:i A').' PHT',
            'read_at' => $notification->read_at?->toIso8601String(),
            'sort' => $notification->created_at->getTimestamp(),
        ]);

        $intakeItems = $this->intakeNotifications($request)->with('application')->latest('created_at')->latest('id')->limit(20)->get()
            ->map(fn (PpiDirectorNotification $notification) => [
                'id' => 'ppi-'.$notification->id,
                'title' => $notification->title(),
                'message' => $notification->message(),
                'url' => $notification->destination(),
                'read_url' => route('account.notifications.read', 'ppi-'.$notification->id, absolute: false),
                'time' => $notification->created_at->timezone('Asia/Manila')->format('M j, Y, g:i A').' PHT',
                'read_at' => $notification->read_at?->toIso8601String(),
                'sort' => $notification->created_at->getTimestamp(),
            ]);
        $items = $items->concat($intakeItems)->sortByDesc('sort')->take(20)->values()->map(function (array $item): array {
            unset($item['sort']);

            return $item;
        });

        return $this->response(['items' => $items, 'unread_count' => $this->unreadCount($request)]);
    }

    public function count(Request $request): JsonResponse
    {
        return $this->response(['unread_count' => $this->unreadCount($request)]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $query = $this->owned($request);
        if (str_starts_with($notification, 'ppi-')) {
            $query = $this->intakeNotifications($request);
            $notification = substr($notification, 4);
        }

        $record = (clone $query)->whereKey($notification)->firstOrFail();
        (clone $query)->whereKey($record->id)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
        $record->refresh();

        return $this->response(['read_at' => $record->read_at->toIso8601String(), 'unread_count' => $this->unreadCount($request)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->owned($request)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        $this->intakeNotifications($request)->unread()->update(['read_at' => now()]);

        return $this->response(['unread_count' => $this->unreadCount($request)]);
    }

    private function unreadCount(Request $request): int
    {
        return $this->owned($request)->whereNull('read_at')->count()
            + $this->intakeNotifications($request)->unread()->count();
    }

    private function intakeNotifications(Request $request): Builder
    {
        return PpiDirectorNotification::query()->forRecipient($request->user())->whereHas('application');
    }

    /** @return Builder<AccountNotification> */
    private function owned(Request $request): Builder
    {
        Gate::authorize('viewAccountNotifications', User::class);

        return AccountNotification::forRecipient($request->user());
    }

    private function response(array $data): JsonResponse
    {
        return response()->json($data)->withHeaders(['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
