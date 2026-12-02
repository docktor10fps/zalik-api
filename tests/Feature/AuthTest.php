<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsFixtures;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private function registrationData(array $overrides = []): array
    {
        return [
            'name'                  => 'Anna Koval',
            'email'                 => 'anna@example.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
            ...$overrides,
        ];
    }

    public function test_user_can_register_and_gets_a_token(): void
    {
        $response = $this->postJson('/api/auth/register', $this->registrationData());

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']])
            ->assertJsonPath('user.name', 'Anna Koval')
            ->assertJsonPath('user.email', 'anna@example.com')
            ->assertJsonPath('user.role', 'user')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('users', ['email' => 'anna@example.com']);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_password_is_stored_hashed(): void
    {
        $this->postJson('/api/auth/register', $this->registrationData())->assertCreated();

        $stored = User::where('email', 'anna@example.com')->firstOrFail()->password;

        $this->assertNotSame('secret123', $stored);
        $this->assertTrue(Hash::check('secret123', $stored));
    }

    public function test_token_from_registration_opens_protected_routes(): void
    {
        $token = $this->postJson('/api/auth/register', $this->registrationData())->json('token');

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'anna@example.com');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidRegistrations(): array
    {
        return [
            'missing name'          => [['name' => ''], 'name'],
            'name too long'         => [['name' => str_repeat('a', 256)], 'name'],
            'missing email'         => [['email' => ''], 'email'],
            'malformed email'       => [['email' => 'not-an-email'], 'email'],
            'missing password'      => [['password' => '', 'password_confirmation' => ''], 'password'],
            'password too short'    => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'password not repeated' => [['password_confirmation' => 'different123'], 'password'],
        ];
    }

    #[DataProvider('invalidRegistrations')]
    public function test_registration_rejects_invalid_data(array $overrides, string $field): void
    {
        $this->postJson('/api/auth/register', $this->registrationData($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_an_email_that_is_already_taken(): void
    {
        User::factory()->create(['email' => 'anna@example.com']);

        $this->postJson('/api/auth/register', $this->registrationData())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_registration_cannot_make_the_user_an_admin(): void
    {
        $this->postJson('/api/auth/register', $this->registrationData(['role' => 'admin']))
            ->assertCreated()
            ->assertJsonPath('user.role', 'user');

        $this->assertFalse(User::firstOrFail()->isAdmin());
    }

    public function test_user_can_log_in_with_correct_credentials(): void
    {
        $user = User::factory()->create(['email' => 'anna@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'anna@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']])
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_login_fails_with_a_wrong_password(): void
    {
        User::factory()->create(['email' => 'anna@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'anna@example.com', 'password' => 'wrong-password'])
            ->assertUnauthorized();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_fails_for_an_unknown_email(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertUnauthorized();
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->postJson('/api/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_is_rate_limited_to_ten_attempts_a_minute(): void
    {
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'password'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertStatus(429);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_the_signed_in_user_without_secrets(): void
    {
        $user = $this->signIn();

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token');
    }

    public function test_logout_revokes_the_token(): void
    {
        User::factory()->create(['email' => 'anna@example.com']);
        $token = $this->postJson('/api/auth/login', ['email' => 'anna@example.com', 'password' => 'password'])
            ->json('token');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($token)->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Successfully logged out');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/auth/logout')->assertUnauthorized();
    }
}
