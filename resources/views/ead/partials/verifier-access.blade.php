{{--
    Read-only links for the site's accredited verifier (EAD requires
    verification from reporting year 2026). The link is shown once; each view
    and download is listed under it, so the operator can show who saw what.

    Data: $verifierLinks, $verifierEvents, $canEdit, $outputsBlocked, $template,
          $facility, $location, $year, $input, $label
--}}
<div class="card mb-6"><div class="card-body">
    <h4 class="font-semibold text-gray-900">Verifier access</h4>
    <p class="text-xs text-gray-500 mt-1 max-w-3xl">
        EAD requires an accredited verifier to check the report, with a site visit. Give them a read-only link instead of a login:
        they see the emissions, every entry with its document, the approval status, and can download the workbook and evidence pack.
        You can withdraw it at any time, and every visit and download is recorded below.
    </p>

    @if(session('ead_verifier_url'))
        <div class="mt-4 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3">
            <label class="block text-xs font-medium text-sky-900 mb-1" for="ead-verifier-url">Verifier link, shown only now. Anyone with it can view this site's report until it expires, so send it only to the verifier.</label>
            <input id="ead-verifier-url" readonly value="{{ session('ead_verifier_url') }}" onclick="this.select()" class="w-full border border-sky-200 bg-white rounded-lg px-3 py-2 text-sm font-mono">
        </div>
    @endif

    @if($verifierLinks->isNotEmpty())
        <div class="overflow-x-auto mt-4">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 border-b">
                        <th class="py-2 pr-3">Verifier</th>
                        <th class="py-2 pr-3">Status</th>
                        <th class="py-2 pr-3">Activity</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($verifierLinks as $link)
                        @php
                            $state = $link->state();
                            [$stateLabel, $stateClasses] = [
                                'active' => ['Active until ' . $link->expires_at->format('d M Y'), 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                                'expired' => ['Expired ' . $link->expires_at->format('d M Y'), 'bg-gray-50 text-gray-700 border-gray-200'],
                                'revoked' => ['Withdrawn ' . $link->revoked_at?->format('d M Y'), 'bg-gray-50 text-gray-700 border-gray-200'],
                            ][$state];
                        @endphp
                        <tr class="border-b last:border-0 align-top">
                            <td class="py-2 pr-3">
                                <div class="text-gray-900">{{ $link->verifier_name }}</div>
                                <div class="text-xs text-gray-500">{{ $link->verifier_email }}@if($link->verifier_organisation) · {{ $link->verifier_organisation }}@endif</div>
                                <div class="text-xs text-gray-400">Shared {{ $link->created_at->format('d M Y') }}</div>
                            </td>
                            <td class="py-2 pr-3"><span class="inline-block border rounded-full px-2 py-0.5 text-xs whitespace-nowrap {{ $stateClasses }}">{{ $stateLabel }}</span></td>
                            <td class="py-2 pr-3 text-xs text-gray-600">
                                @forelse($link->events->take(5) as $event)
                                    <div>{{ $event->created_at->format('d M Y, H:i') }} · {{ $verifierEvents[$event->action] ?? $event->action }}</div>
                                @empty
                                    <span class="text-gray-400">Not opened yet</span>
                                @endforelse
                                @if($link->events->count() > 5)
                                    <div class="text-gray-400">and {{ $link->events->count() - 5 }} earlier</div>
                                @endif
                            </td>
                            <td class="py-2 text-right">
                                @if($canEdit && $state === 'active')
                                    <form method="POST" action="{{ route('reports.ead.verifier.revoke', [$location->id, $link->id]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-secondary text-xs py-1.5">Withdraw</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($canEdit)
        @if($outputsBlocked)
            <p class="text-sm text-gray-600 mt-4">Add Full MRV for this site and year first: the verifier needs the complete report.</p>
        @elseif(!$template)
            <p class="text-sm text-gray-600 mt-4">Upload the blank EAD template first.</p>
        @elseif(!$facility->exists)
            <p class="text-sm text-gray-600 mt-4">Save the facility details below first.</p>
        @else
            <form method="POST" action="{{ route('reports.ead.verifier.create', $location->id) }}" class="mt-4 grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <div>
                    <label class="{{ $label }}" for="verifier_name">Verifier's name</label>
                    <input id="verifier_name" name="verifier_name" required value="{{ old('verifier_name') }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="{{ $label }}" for="verifier_email">Email</label>
                    <input id="verifier_email" name="verifier_email" type="email" required value="{{ old('verifier_email') }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="{{ $label }}" for="verifier_organisation">Verification body</label>
                    <input id="verifier_organisation" name="verifier_organisation" value="{{ old('verifier_organisation') }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="{{ $label }}" for="verifier_days">Valid for</label>
                    <select id="verifier_days" name="days" class="{{ $input }}">
                        @foreach(config('ead.verifier.link_days') as $days)
                            <option value="{{ $days }}" @selected((int) old('days', config('ead.verifier.default_link_days')) === $days)>{{ $days }} days</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Share with verifier</button>
            </form>
            <p class="text-xs text-gray-500 mt-2">The verifier sees {{ $year }}'s figures as they are when they open the link, plus the approved workbook if the client has approved it.</p>
        @endif
    @endif
</div></div>
