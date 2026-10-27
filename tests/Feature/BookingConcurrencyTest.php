<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\LivingArea;
use App\Models\User;
use Database\Seeders\LivingAreaSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingConcurrencyTest extends TestCase
{
    public function test_simultaneous_creations_approvals_and_edits_do_not_double_book(): void
    {
        $originalConnection = config('database.default');
        $database = tempnam(sys_get_temp_dir(), 'thunderpoint-race-');
        config(['database.connections.race' => array_merge(config('database.connections.sqlite'), ['database' => $database]), 'database.default' => 'race']);

        try {
            $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
            $this->seed(LivingAreaSeeder::class);
            $admin = User::factory()->create(['site_role' => 'admin']);
            $area = LivingArea::firstOrFail();

            foreach ([['create', 'create'], ['approve', 'approve'], ['update', 'create'], ['approve', 'create']] as $modes) {
                Booking::query()->delete();
                DB::table('jobs')->delete();
                foreach ($modes as $index => $mode) {
                    if ($mode !== 'create') {
                        Booking::create([
                            'booking_group' => 'race-'.$index, 'living_area_id' => $area->id,
                            'created_by' => $admin->id, 'guest_name' => 'Race Guest',
                            'start_date' => $mode === 'update' ? '2030-07-10' : '2030-06-10',
                            'end_date' => $mode === 'update' ? '2030-07-12' : '2030-06-12',
                            'status' => $mode === 'update' ? Booking::STATUS_ACTIVE : Booking::STATUS_DRAFT,
                        ]);
                    }
                }

                $workers = [];
                try {
                    foreach ($modes as $index => $mode) {
                        $pipes = [];
                        $process = proc_open([PHP_BINARY, base_path('tests/Support/booking-race-worker.php'), $database, $mode, 'race-'.$index], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                        $this->assertIsResource($process);
                        $workers[] = [$process, $pipes];
                        stream_set_timeout($pipes[1], 10);
                        $this->assertSame("ready\n", fgets($pipes[1]));
                    }
                    foreach ($workers as [$process, $pipes]) {
                        fwrite($pipes[0], "go\n");
                        fclose($pipes[0]);
                    }
                    $results = [];
                    foreach ($workers as [$process, $pipes]) {
                        $results[] = trim(stream_get_contents($pipes[1]));
                        $errors = stream_get_contents($pipes[2]);
                        fclose($pipes[1]);
                        fclose($pipes[2]);
                        $this->assertSame(0, proc_close($process), $errors);
                    }
                    $workers = [];
                    sort($results);
                    $this->assertSame(['conflict', 'saved'], $results, implode('/', $modes));
                    $this->assertSame(1, Booking::blocking()->overlapping('2030-06-10', '2030-06-12')->count());
                } finally {
                    foreach ($workers as [$process, $pipes]) {
                        if (is_resource($process)) {
                            proc_terminate($process);
                            proc_close($process);
                        }
                    }
                }
            }
        } finally {
            DB::purge('race');
            config(['database.default' => $originalConnection]);
            @unlink($database);
        }
    }
}
