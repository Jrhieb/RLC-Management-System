<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class StaffEmailChallenge
{
    public const SESSION_KEY = 'staff_email_login.challenge';

    public const VERIFIED_KEY = 'staff_email_login.verified';

    public const ORIGIN_KEY = 'staff_email_login.origin';

    public const PANEL_KEY = 'staff_email_login.panel';

    private const SEND_KEY_PREFIX = 'staff-email-send:';

    public function start(Request $request, User $user): void
    {
        $id = Str::random(48);
        $challenge = [
            'user' => $user->getKey(), 'email' => $user->email,
            'initial_verification' => $user->needsStaffEmailEnrollment(),
            'credential' => hash('sha256', $user->getAuthPassword()),
            'deadline' => now()->addMinutes(10)->timestamp, 'attempts' => 0,
        ];
        $this->send($request, $id, $challenge);
        $request->session()->forget('login');
        $request->session()->put(self::SESSION_KEY, $id);
    }

    public static function publicLoginOrigin(Request $request): ?string
    {
        $origin = $request->input('login_return_to');
        if (! is_string($origin) || strlen($origin) > 4096 || ! str_starts_with($origin, '/')
            || str_contains($origin, '\\') || preg_match('/[\x00-\x20\x7f]/', $origin)) {
            return null;
        }

        $paths = array_map(fn (string $name): string => route($name, absolute: false),
            ['home', 'about', 'programs', 'public.activities.index', 'public.contact', 'program-application', 'sitemap']);

        return in_array(strtok($origin, '?#'), $paths, true) ? $origin : null;
    }

    public static function panelDestination(Request $request): string
    {
        $origin = $request->session()->get(self::ORIGIN_KEY);
        if (is_string($origin) && $request->session()->has(self::SESSION_KEY)) {
            $request->session()->flash(self::PANEL_KEY, strtok($origin, '?#'));

            return $origin;
        }

        return route('staff-email.challenge');
    }

    public function resend(Request $request): void
    {
        $id = $this->id($request);
        Cache::lock('staff-email-lock:'.$id, 30)->block(5, function () use ($request, $id): void {
            $challenge = $this->challenge($id);
            $this->user($challenge);
            $this->send($request, $id, $challenge);
        });
    }

    /** @return array{email: string, resendIn: int}|null */
    public function presentation(Request $request): ?array
    {
        $challenge = Cache::get($this->key($this->id($request)));
        if (! is_array($challenge)) {
            return null;
        }

        [$local, $domain] = explode('@', $challenge['email'], 2);

        return [
            'email' => Str::substr($local, 0, 1).'***@'.$domain,
            'resendIn' => RateLimiter::availableIn(self::SEND_KEY_PREFIX.$challenge['user'].':minute'),
        ];
    }

    public function verify(Request $request, string $code): User
    {
        $id = $this->id($request);

        return Cache::lock('staff-email-lock:'.$id, 30)->block(5, function () use ($id, $code): User {
            $challenge = $this->challenge($id);
            $user = $this->user($challenge);
            if ($challenge['expires'] <= now()->timestamp) {
                throw ValidationException::withMessages(['code' => 'This code expired. Request a new code.']);
            }
            if (! hash_equals($challenge['digest'], $this->digest($id, $code))) {
                $challenge['attempts']++;
                Cache::put($this->key($id), $challenge, $challenge['deadline'] - now()->timestamp);
                throw ValidationException::withMessages(['code' => 'The code is incorrect. Try again.']);
            }

            if ($challenge['initial_verification'] ?? false) {
                $updated = User::query()->whereKey($user->id)->where('email', $challenge['email'])
                    ->where('password', $user->getAuthPassword())->whereNull('email_verified_at')
                    ->where('approval_status', '!=', 'rejected')->update(['email_verified_at' => now()]);
                if ($updated !== 1) {
                    throw ValidationException::withMessages(['code' => 'Verification ended. Return to sign in to start again.']);
                }
                $user->refresh();
            }

            Cache::forget($this->key($id));

            return $user;
        });
    }

    /** @param array{user: int, email: string, credential: string, deadline: int, attempts: int, digest?: string} $challenge */
    private function send(Request $request, string $id, array $challenge): void
    {
        $accountKey = self::SEND_KEY_PREFIX.$challenge['user'];
        $ipKey = 'staff-email-ip:'.hash('sha256', (string) $request->ip());
        if (! RateLimiter::attempt($ipKey, 15, fn () => true, 3600)
            || ! RateLimiter::attempt($accountKey.':minute', 1, fn () => true, 60)
            || ! RateLimiter::attempt($accountKey.':hour', 5, fn () => true, 3600)) {
            throw ValidationException::withMessages(['code' => 'Too many code requests. Wait before trying again.']);
        }

        do {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $digest = $this->digest($id, $code);
        } while (hash_equals($challenge['digest'] ?? '', $digest));

        try {
            Mail::raw("Your RLC sign-in code is\n\n$code\n\nIt expires in five minutes.", function ($message) use ($challenge): void {
                $message->to($challenge['email'])->subject('Your RLC sign-in code');
            });
        } catch (TransportExceptionInterface) {
            throw ValidationException::withMessages(['code' => 'Email delivery is unavailable. Try again shortly.']);
        }

        $challenge['digest'] = $digest;
        $challenge['expires'] = min($challenge['deadline'], now()->addMinutes(5)->timestamp);
        Cache::put($this->key($id), $challenge, $challenge['deadline'] - now()->timestamp);
    }

    private function id(Request $request): string
    {
        $id = $request->session()->get(self::SESSION_KEY);
        abort_unless(is_string($id), 403);

        return $id;
    }

    /** @return array{user: int, email: string, credential: string, deadline: int, attempts: int, expires: int, digest: string} */
    private function challenge(string $id): array
    {
        $challenge = Cache::get($this->key($id));
        if (! is_array($challenge) || $challenge['deadline'] <= now()->timestamp || $challenge['attempts'] >= 5) {
            throw ValidationException::withMessages(['code' => 'Verification ended. Return to sign in to start again.']);
        }

        return $challenge;
    }

    /** @param array{user: int, email: string, credential: string} $challenge */
    private function user(array $challenge): User
    {
        $user = User::find($challenge['user']);
        $eligible = ($challenge['initial_verification'] ?? false) ? $user?->needsStaffEmailEnrollment() : $user?->canAccessStaff();
        if (! $eligible || $user->email !== $challenge['email']
            || ! hash_equals($challenge['credential'], hash('sha256', $user->getAuthPassword()))) {
            throw ValidationException::withMessages(['code' => 'Verification ended. Return to sign in to start again.']);
        }

        return $user;
    }

    private function key(string $id): string
    {
        return 'staff-email-challenge:'.$id;
    }

    private function digest(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.':'.$code, config('app.key'));
    }
}
