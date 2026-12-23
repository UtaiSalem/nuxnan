<?php

namespace Tests\Feature\Academy;

use App\Models\Academy;
use App\Models\AcademyMember;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffProfileNameDeriveTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Academy, 1: User} */
    private function context(): array
    {
        $owner = User::factory()->create();
        $academy = Academy::factory()->create(['user_id' => $owner->id]);
        AcademyMember::create(['academy_id' => $academy->id, 'user_id' => $owner->id, 'academy_role_id' => null, 'status' => 2]);

        return [$academy, $owner];
    }

    public function test_full_name_falls_back_to_user_name_when_profile_names_are_null(): void
    {
        [$academy] = $this->context();
        $user = User::factory()->create(['name' => 'สมชาย ใจดี']);

        $staff = StaffProfile::create([
            'academy_id' => $academy->id,
            'user_id' => $user->id,
            'employee_id' => 'EMP001',
            'title_prefix' => 'นาย',
            'first_name' => null,
            'last_name' => null,
            'hire_date' => '2026-05-01',
        ]);

        $this->assertSame($user->name, $staff->full_name);
    }

    public function test_full_name_falls_back_to_user_name_when_profile_names_are_empty_strings(): void
    {
        [$academy] = $this->context();
        $user = User::factory()->create(['name' => 'วิชัย ตั้งใจ']);

        $staff = StaffProfile::create([
            'academy_id' => $academy->id,
            'user_id' => $user->id,
            'employee_id' => 'EMP002',
            'title_prefix' => 'นาย',
            'first_name' => '',
            'last_name' => '',
            'hire_date' => '2026-05-01',
        ]);

        $this->assertSame($user->name, $staff->full_name);
    }

    public function test_full_name_uses_profile_name_with_prefix_when_present(): void
    {
        [$academy] = $this->context();
        $user = User::factory()->create(['name' => 'ชื่อบัญชี ผู้ใช้']);

        $staff = StaffProfile::create([
            'academy_id' => $academy->id,
            'user_id' => $user->id,
            'employee_id' => 'EMP003',
            'title_prefix' => 'นาง',
            'first_name' => 'สมหญิง',
            'last_name' => 'รักเรียน',
            'hire_date' => '2026-05-01',
        ]);

        $this->assertSame('นาง สมหญิง รักเรียน', $staff->full_name);
        $this->assertNotSame($user->name, $staff->full_name);
    }

    public function test_full_name_is_empty_string_when_neither_profile_nor_user_has_a_name(): void
    {
        [$academy] = $this->context();
        $user = User::factory()->create(['name' => '']);

        $staff = StaffProfile::create([
            'academy_id' => $academy->id,
            'user_id' => $user->id,
            'employee_id' => 'EMP004',
            'first_name' => null,
            'last_name' => null,
            'hire_date' => '2026-05-01',
        ]);

        $this->assertSame('', $staff->full_name);
    }

    public function test_search_matches_user_name_and_still_matches_profile_name(): void
    {
        [$academy] = $this->context();
        $derivedUser = User::factory()->create(['name' => 'นภา ฟ้าใส']);
        $namedUser = User::factory()->create(['name' => 'บัญชี อื่น']);

        $derivedStaff = StaffProfile::create([
            'academy_id' => $academy->id,
            'user_id' => $derivedUser->id,
            'employee_id' => 'EMP005',
            'first_name' => null,
            'last_name' => null,
            'hire_date' => '2026-05-01',
        ]);

        $namedStaff = StaffProfile::create([
            'academy_id' => $academy->id,
            'user_id' => $namedUser->id,
            'employee_id' => 'EMP006',
            'title_prefix' => 'นาง',
            'first_name' => 'สมหญิง',
            'last_name' => 'รักเรียน',
            'hire_date' => '2026-05-01',
        ]);

        $byUserName = StaffProfile::search('ฟ้าใส')
            ->where('academy_id', $academy->id)
            ->get();

        $this->assertCount(1, $byUserName);
        $this->assertSame($derivedStaff->id, $byUserName->first()->id);

        $byProfileName = StaffProfile::search('รักเรียน')
            ->where('academy_id', $academy->id)
            ->get();

        $this->assertCount(1, $byProfileName);
        $this->assertSame($namedStaff->id, $byProfileName->first()->id);
    }
}
