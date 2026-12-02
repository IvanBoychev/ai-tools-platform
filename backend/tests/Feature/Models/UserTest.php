<?php

namespace Tests\Feature\Models;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function secretAttributes(): array
    {
        return [
            'password' => ['password'],
            'remember_token' => ['remember_token'],
            'two_factor_secret' => ['two_factor_secret'],
            'two_factor_recovery_codes' => ['two_factor_recovery_codes'],
        ];
    }

    #[DataProvider('secretAttributes')]
    public function test_serialization_hides_the_secret_attribute(string $attribute): void
    {
        $user = User::factory()->make()->forceFill([
            'two_factor_secret' => 'plain-two-factor-secret',
            'two_factor_recovery_codes' => '["plain-recovery-code"]',
        ]);

        $serialized = $user->toArray();

        $this->assertArrayHasKey($attribute, $user->getAttributes());
        $this->assertArrayNotHasKey($attribute, $serialized);
    }
}
