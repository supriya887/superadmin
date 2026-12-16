<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmAttendanceSession;
use App\Models\CrmUser;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function status(Request $request)
    {
        $user = $this->attendanceUser($request);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        return response()->json([
            'success' => true,
            'message' => 'Attendance status fetched.',
            'data' => $this->statusData($user),
        ]);
    }

    public function action(Request $request)
    {
        $user = $this->attendanceUser($request);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $action = strtolower(trim((string) $request->input('action', '')));
        if (!in_array($action, ['check_in', 'check_out'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'action is required and must be check_in or check_out.',
            ], 422);
        }

        if ($action === 'check_in') {
            $token = $user->currentAccessToken();
            $tokenId = $token && method_exists($token, 'getKey') ? (int) $token->getKey() : null;
            $result = CrmAttendanceSession::recordCheckIn($user, $request, $tokenId);

            if (!$result['created']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['error'] ?? 'There is already an open check-in for this shift.',
                    'data' => $this->statusData($user),
                ], 409);
            }

            $message = 'Checked in successfully.';
        } else {
            if (!CrmAttendanceSession::recordCheckOut($user)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No active check-in was found for the current shift.',
                    'data' => $this->statusData($user),
                ], 409);
            }

            $message = 'Checked out successfully.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $this->statusData($user),
        ]);
    }

    protected function attendanceUser(Request $request): ?CrmUser
    {
        $user = $request->user('crm') ?: $request->user();

        return $user instanceof CrmUser ? $user : null;
    }

    protected function statusData(CrmUser $user): array
    {
        $today = now();
        $window = CrmAttendanceSession::shiftWindow($user, $today);
        $session = CrmAttendanceSession::query()
            ->where('user_id', $user->id)
            ->where('scheduled_start_at', $window['start'])
            ->orderByDesc('login_at')
            ->first();
        $previousSession = CrmAttendanceSession::query()
            ->where('user_id', $user->id)
            ->where('scheduled_start_at', '<', $window['start'])
            ->orderByDesc('scheduled_start_at')
            ->first();
        $missedSession = $previousSession && $previousSession->missedCheckOut()
            ? $previousSession
            : null;
        $canCheckOut = $session?->isOpen() ?? false;
        $canCheckIn = $window['active'] && !$canCheckOut;
        $waitingForShift = !$window['active'];
        $status = $session
            ? ($canCheckOut ? 'checked_in' : 'checked_out')
            : ($waitingForShift ? 'waiting_for_shift' : 'not_checked_in');
        $message = $missedSession
            ? 'You did not check out on ' . ($missedSession->scheduled_start_at ?: $missedSession->login_at)->format('d M Y') . '.'
            : ($waitingForShift
                ? 'Check-in opens at ' . $window['start']->format('d M Y h:i A') . '.'
                : null);

        return [
            'date' => $today->toDateString(),
            'status' => $status,
            'check_in_at' => $session?->login_at?->toIso8601String(),
            'check_in_time' => $session?->login_at?->format('h:i A'),
            'check_out_at' => $session?->logout_at?->toIso8601String(),
            'check_out_time' => $session?->logout_at?->format('h:i A'),
            'can_check_in' => $canCheckIn,
            'can_check_out' => $canCheckOut,
            'shift_start_at' => $window['start']->toIso8601String(),
            'shift_end_at' => $window['end']->toIso8601String(),
            'next_shift_start_at' => ($window['active'] ? $window['start']->copy()->addDay() : $window['start'])
                ->toIso8601String(),
            'missed_previous_check_out' => (bool) $missedSession,
            'missed_previous_check_out_date' => $missedSession
                ? ($missedSession->scheduled_start_at ?: $missedSession->login_at)->toDateString()
                : null,
            'message' => $message,
        ];
    }
}
