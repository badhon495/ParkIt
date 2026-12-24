<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(today()->setTime(12, 0)); // Tests that jump ahead must not cross midnight by accident.
    }

    protected function makeUser(string $type = 'user', array $columns = []): int
    {
        static $count = 0;
        $count++;

        return DB::table('users')->insertGetId([
            'name' => "Person {$count}",
            'email' => "person{$count}@example.test",
            'phone' => '017'.str_pad((string) $count, 8, '0', STR_PAD_LEFT),
            'type' => $type,
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            ...$columns,
        ]);
    }

    protected function makeGarage(?int $ownerId, array $columns = []): int
    {
        return DB::table('parking_details')->insertGetId([
            'usr_id' => $ownerId,
            'rent' => 100,
            'parking_type' => 'residential',
            'area' => 'badda',
            'division' => 'Dhaka',
            'location' => 'House 1',
            'camera' => true,
            'guard' => false,
            'indoor' => 'indoor',
            'approved' => true,
            'slots' => json_encode(['8', '9', '10', '11']), // strings, as older rows hold them
            ...$columns,
        ], 'garage_id');
    }

    protected function signedInAs(int $userId): static
    {
        return $this->withSession([
            'user_id' => $userId,
            'user_type' => DB::table('users')->where('id', $userId)->value('type'),
            'user_key' => hash_hmac('sha256', DB::table('users')->where('id', $userId)->value('password'), config('app.key')),
        ]);
    }
}
