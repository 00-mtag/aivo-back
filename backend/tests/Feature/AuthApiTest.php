<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetLinkNotification;
use App\Services\GoogleIdentityVerifier;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receive_a_token(): void
    {
        $response = $this->postJson('/api/register', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'username' => 'jane_doe',
            'email' => 'jane@example.com',
            'phone_number' => '09171234567',
            'password' => 'secure-password',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.username', 'jane_doe')
            ->assertJsonPath('user.first_name', 'Jane')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['access_token']);

        $this->assertDatabaseHas('users', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'username' => 'jane_doe',
            'email' => 'jane@example.com',
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => 1,
            'phone_number' => '09171234567',
        ]);
    }

    public function test_registration_validates_required_fields_and_unique_values(): void
    {
        User::factory()->create([
            'username' => 'existing_user',
            'email' => 'existing@example.com',
        ]);

        $this->postJson('/api/register', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'username' => 'existing_user',
            'email' => 'existing@example.com',
            'password' => 'short',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'email', 'password']);
    }

    public function test_user_can_log_in_with_email_and_password(): void
    {
        User::factory()->create([
            'email' => 'jane@example.com',
            'password' => 'secure-password',
        ]);

        $this->postJson('/api/login', [
            'email' => 'jane@example.com',
            'password' => 'secure-password',
        ])->assertOk()
            ->assertJsonPath('user.email', 'jane@example.com')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['access_token']);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->postJson('/api/login', [
            'email' => 'jane@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid credentials');
    }

    public function test_forgot_password_sends_a_link_and_reset_token_is_single_use(): void
    {
        Notification::fake();
        config(['services.frontend_url' => 'https://aivofit.pro']);
        $user = User::factory()->create(['email' => 'jane@example.com']);
        $user->createToken('existing-session');

        $this->postJson('/api/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('message', 'If an account exists for that email, a password reset link is on its way.');

        Notification::assertSentTo($user, PasswordResetLinkNotification::class);
        $notification = Notification::sent($user, PasswordResetLinkNotification::class)->first();
        $mail = $notification->toMail($user);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $notification->token);
        $this->assertStringStartsWith('https://aivofit.pro/reset-password?', $mail->actionUrl);
        parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $query);
        $this->assertSame($notification->token, $query['token']);
        $this->assertSame($user->email, $query['email']);
        $this->assertStringContainsString('10 minutes', implode(' ', array_merge($mail->introLines, $mail->outroLines)));
        $resetHash = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');
        $this->assertNotSame($notification->token, $resetHash);
        $this->assertTrue(Hash::check($notification->token, $resetHash));

        $this->travel(9)->minutes();
        $payload = [
            'email' => $user->email,
            'token' => $notification->token,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ];

        $resetResponse = $this->postJson('/api/reset-password', $payload)
            ->assertOk()
            ->assertJsonPath('message', 'Your password has been reset.')
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['access_token']);

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->withToken($resetResponse->json('access_token'))
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', $user->email);

        $this->postJson('/api/reset-password', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_forgot_password_does_not_disclose_unknown_email_addresses(): void
    {
        Notification::fake();

        $this->postJson('/api/forgot-password', ['email' => 'unknown@example.com'])
            ->assertOk()
            ->assertJsonPath('message', 'If an account exists for that email, a password reset link is on its way.');

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/forgot-password', [
                'email' => 'unknown@example.com',
            ]);
        }

        $this->postJson('/api/forgot-password', [
            'email' => 'unknown@example.com',
        ])->assertTooManyRequests();
    }

    public function test_reset_password_rejects_a_mismatched_confirmation(): void
    {
        $this->postJson('/api/reset-password', [
            'email' => 'jane@example.com',
            'token' => str_repeat('a', 64),
            'password' => 'new-secure-password',
            'password_confirmation' => 'different-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_reset_password_rejects_an_expired_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'jane@example.com']);

        $this->postJson('/api/forgot-password', ['email' => $user->email]);
        $notification = Notification::sent($user, PasswordResetLinkNotification::class)->first();
        $this->travel(11)->minutes();

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $notification->token,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_google_sign_in_creates_a_user_with_google_name_as_username(): void
    {
        $this->mockGoogleIdentity([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'email_verified' => true,
        ]);

        $this->postJson('/api/auth/google', ['credential' => 'google-id-token'])
            ->assertCreated()
            ->assertJsonPath('user.username', 'Jane Doe')
            ->assertJsonPath('user.email', 'jane@example.com')
            ->assertJsonStructure(['access_token', 'token_type']);

        $this->assertDatabaseHas('users', [
            'username' => 'Jane Doe',
            'email' => 'jane@example.com',
        ]);
    }

    public function test_google_sign_in_makes_duplicate_names_unique(): void
    {
        User::factory()->create(['username' => 'Jane Doe']);
        $this->mockGoogleIdentity([
            'name' => 'Jane Doe',
            'email' => 'another-jane@example.com',
            'email_verified' => true,
        ]);

        $this->postJson('/api/auth/google', ['credential' => 'google-id-token'])
            ->assertCreated()
            ->assertJsonPath('user.username', 'Jane Doe 2');
    }

    public function test_google_sign_in_reuses_an_account_with_the_verified_email(): void
    {
        $user = User::factory()->create([
            'username' => 'jane_local',
            'email' => 'jane@example.com',
        ]);
        $this->mockGoogleIdentity([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'email_verified' => true,
        ]);

        $this->postJson('/api/auth/google', ['credential' => 'google-id-token'])
            ->assertOk()
            ->assertJsonPath('user.user_id', $user->user_id)
            ->assertJsonPath('user.username', 'jane_local');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_google_sign_in_rejects_unverified_email(): void
    {
        $this->mockGoogleIdentity([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'email_verified' => false,
        ]);

        $this->postJson('/api/auth/google', ['credential' => 'google-id-token'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Google sign-in could not be verified.');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out successfully');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_authenticated_user_can_change_email_and_must_verify_the_new_address(): void
    {
        $user = User::factory()->create([
            'email' => 'old@example.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->putJson('/api/user/email', ['email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('user.email', 'new@example.com')
            ->assertJsonPath('user.email_verified_at', null);

        $this->assertDatabaseHas('users', [
            'user_id' => $user->user_id,
            'email' => 'new@example.com',
            'email_verified_at' => null,
        ]);
    }

    public function test_email_cannot_be_changed_to_another_users_address(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/api/user/email', ['email' => 'taken@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_authenticated_user_can_request_and_complete_email_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null]);
        config(['services.frontend_url' => 'https://aivo.example']);

        $this->actingAs($user)
            ->postJson('/api/email/verification-notification')
            ->assertAccepted()
            ->assertJsonPath('message', 'Verification link sent.');

        Notification::assertSentTo($user, VerifyEmail::class);
        $verificationUrl = Notification::sent($user, VerifyEmail::class)->first()->toMail($user)->actionUrl;

        $this->get($verificationUrl)
            ->assertRedirect('https://aivo.example/email-verified?status=success&user_id='.$user->user_id);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_email_verification_rejects_an_unsigned_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null]);
        config(['services.frontend_url' => 'https://aivo.example']);

        $this->actingAs($user)->postJson('/api/email/verification-notification');
        $verificationUrl = Notification::sent($user, VerifyEmail::class)->first()->toMail($user)->actionUrl;

        $this->get(strtok($verificationUrl, '?'))
            ->assertRedirect('https://aivo.example/email-verified?status=invalid');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    private function mockGoogleIdentity(array $identity): void
    {
        $verifier = Mockery::mock(GoogleIdentityVerifier::class);
        $verifier->shouldReceive('verify')
            ->once()
            ->with('google-id-token')
            ->andReturn($identity);

        $this->app->instance(GoogleIdentityVerifier::class, $verifier);
    }
}
