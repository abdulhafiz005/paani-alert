<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ChangeLeakTicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateLeakTicketStatusRequest;
use App\Models\LeakTicket;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class LeakTicketStatusController extends Controller
{
    public function update(
        UpdateLeakTicketStatusRequest $request,
        LeakTicket $leakTicket,
        ChangeLeakTicketStatus $action,
    ): RedirectResponse {
        /** @var User $admin */
        $admin = $request->user();

        $action->handle($leakTicket, $request->status(), $admin);

        return redirect()->route('admin.leaks.index');
    }
}
