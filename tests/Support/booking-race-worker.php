<?php

use App\Http\Controllers\AdminBookingApprovalController;
use App\Models\Booking;
use App\Models\LivingArea;
use App\Models\User;
use App\Services\BookingGroupService;
use App\Services\BookingNotificationService;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['app.env' => 'testing', 'database.default' => 'sqlite', 'database.connections.sqlite.database' => $argv[1]]);
DB::purge('sqlite');

// Widen the check/write window so an unprotected implementation reliably races.
$service = new class($app->make(BookingNotificationService::class)) extends BookingGroupService
{
    public function ensureAreasAreAvailable(Collection $livingAreas, CarbonInterface|string $startDate, CarbonInterface|string $endDate, ?string $exceptBookingGroup = null): void
    {
        parent::ensureAreasAreAvailable($livingAreas, $startDate, $endDate, $exceptBookingGroup);
        usleep(150000);
    }
};
$app->instance(BookingGroupService::class, $service);
$user = User::where('site_role', 'admin')->firstOrFail();
$areas = LivingArea::orderBy('id')->take(1)->get();
fwrite(STDOUT, "ready\n");
fgets(STDIN);

try {
    $attributes = ['guest_name' => 'Race Guest', 'start_date' => '2030-06-10', 'end_date' => '2030-06-12'];
    if ($argv[2] === 'approve') {
        $request = Request::create('/', 'PATCH');
        $request->setUserResolver(fn () => $user);
        $app->make(AdminBookingApprovalController::class)($request, $argv[3]);
    } elseif ($argv[2] === 'update') {
        $service->updateActive($user, $argv[3], $areas, $attributes);
    } else {
        $service->create($user, $areas, $attributes, Booking::STATUS_ACTIVE, $user);
    }
    fwrite(STDOUT, "saved\n");
} catch (ValidationException) {
    fwrite(STDOUT, "conflict\n");
}
