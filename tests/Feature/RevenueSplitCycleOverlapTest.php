<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RevenueSplitCycleOverlapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('m_revenue_splits', function (Blueprint $table) {
            $table->id();
            $table->string('company_code')->nullable();
            $table->string('cycle_name')->unique();
            $table->text('description')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('target_pabrik', 15, 2)->default(0);
            $table->decimal('target_owner', 15, 2)->default(0);
            $table->decimal('target_perusahaan', 15, 2)->default(0);
            $table->decimal('total_target', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('status')->default('DRAFT');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('m_revenue_split_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('f_revenue_split_id');
            $table->string('action_type');
            $table->string('description');
            $table->text('metadata')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        DB::table('m_revenue_splits')->insert([
            ['id' => 1, 'company_code' => 'UCP', 'cycle_name' => 'Desember 2026', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'],
            ['id' => 2, 'company_code' => 'UCP', 'cycle_name' => 'Januari 2027', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31'],
            ['id' => 3, 'company_code' => 'OTHER', 'cycle_name' => 'Other company', 'start_date' => '2027-02-01', 'end_date' => '2027-02-28'],
        ]);

        // Route permissions are covered by PermissionRoutesTest; here only the save is under test.
        $this->withoutMiddleware();
        $this->withSession(['user_company_code' => 'UCP']);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('m_revenue_splits');
        Schema::dropIfExists('m_revenue_split_audit_logs');

        parent::tearDown();
    }

    private function create(array $input)
    {
        return $this->postJson(route('master_data.revenue_split.save'), $input + [
            'cycle_name' => 'Februari 2027',
            'start_date' => '2027-02-01',
            'end_date' => '2027-02-28',
            'target_pabrik' => 1,
            'target_owner' => 1,
            'target_perusahaan' => 1,
        ]);
    }

    private function update(array $input)
    {
        return $this->postJson(route('master_data.revenue_split.update'), $input + [
            'id' => 2,
            'cycle_name' => 'Januari 2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
            'target_pabrik' => 1,
            'target_owner' => 1,
            'target_perusahaan' => 1,
            'status' => 'DRAFT',
        ]);
    }

    public function test_a_cycle_on_free_dates_is_created(): void
    {
        $this->create([])->assertOk();
        $this->assertSame(4, DB::table('m_revenue_splits')->count());
    }

    public function test_a_new_cycle_cannot_share_a_day_with_another_cycle(): void
    {
        $response = $this->create(['start_date' => '2026-12-31', 'end_date' => '2027-01-05']);

        $response->assertStatus(400);
        $this->assertStringContainsString('Desember 2026', $response->json('message'));
        $this->assertSame(3, DB::table('m_revenue_splits')->count());
    }

    public function test_another_company_does_not_block_a_cycle(): void
    {
        $this->create(['start_date' => '2027-02-10', 'end_date' => '2027-02-20'])->assertOk();
    }

    public function test_an_edit_that_keeps_its_own_dates_is_saved(): void
    {
        $this->update(['description' => 'new'])->assertOk();
    }

    public function test_an_edit_cannot_stretch_a_cycle_into_another(): void
    {
        $this->update(['start_date' => '2026-12-15'])->assertStatus(400);
        $this->assertSame('2027-01-01', substr(DB::table('m_revenue_splits')->where('id', 2)->value('start_date'), 0, 10));
    }

    public function test_an_edit_cannot_take_the_name_of_another_cycle(): void
    {
        $this->update(['cycle_name' => 'Desember 2026'])->assertStatus(400);
    }
}
