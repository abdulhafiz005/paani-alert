<?php

namespace App\Http\Controllers;

use App\Actions\JoinTankerGroup;
use App\Http\Requests\JoinTankerGroupRequest;
use App\Models\TankerGroup;
use App\Models\TankerGroupMember;
use App\Support\DeviceHash;
use App\Support\TankerGroupData;
use App\Support\TankerRateLimit;
use App\Support\TankerToken;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TankerMemberController extends Controller
{
    /**
     * Join a forming group and send the new member to their private page.
     */
    public function store(JoinTankerGroupRequest $request, TankerGroup $tankerGroup, JoinTankerGroup $action): RedirectResponse
    {
        TankerRateLimit::attempt($request, 'join');

        /** @var array{name: string, phone: string, shares: int|string} $validated */
        $validated = $request->validated();

        $result = $action->handle(
            $tankerGroup,
            [
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'shares' => (int) $validated['shares'],
            ],
            DeviceHash::fromRequest($request),
            DeviceHash::ipFromRequest($request),
        );

        return redirect()->route('tanker.members.show', $result['token']);
    }

    /**
     * Private member page: landmark, members' phones, driver and live tanker position.
     */
    public function show(string $memberToken): Response
    {
        $member = TankerGroupMember::query()
            ->where('token_hash', TankerToken::hash($memberToken))
            ->with(['tankerGroup.area', 'tankerGroup.members'])
            ->firstOrFail();

        $group = $member->tankerGroup;

        return Inertia::render('tanker/member', [
            'group' => TankerGroupData::forMember($group, $member),
            'you' => [
                'shares' => $member->shares,
                'estimated_cost' => $member->shares * $group->costPerShare(),
            ],
        ]);
    }
}
