{{-- props: icons (TransferChallans::poIcons / entryIcons of one row). Grey = nothing sent yet,
     yellow = something not on a challan yet (opens New Challan), green = all on challans (opens it). --}}
@once
    <style>
        .tc-ico { display:inline-flex; align-items:center; gap:2px; padding:0 5px; height:26px; border-radius:4px; font-size:11px; line-height:1; text-decoration:none !important; border:1px solid transparent; vertical-align:middle; }
        .tc-ico small { font-size:10px; font-weight:600; }
        .tc-ico i, .tc-ico small { color:inherit !important; }
        .tc-ico-none { background:#f1f3f5; color:#adb5bd; border-color:#e9ecef; cursor:default; }
        .tc-ico-open { background:#fff4e0; color:#b26a00; border-color:#ffd8a8; }
        .tc-ico-done { background:#e6f7ee; color:#198754; border-color:#b7e4c7; }
        .tc-ico-open:hover { background:#ffe8c2; } .tc-ico-done:hover { background:#cff0dd; }
    </style>
@endonce
@foreach($icons ?? [] as $ic)
    @php $allowed = $ic['url'] && auth()->user()?->can($ic['state'] === 'open' ? 'msfl_transfer_challan.add' : 'msfl_transfer_challan.list'); @endphp
    @if($allowed)
        <a href="{{ $ic['url'] }}" class="tc-ico tc-ico-{{ $ic['state'] }}" title="{{ $ic['title'] }}"><i class="fa-solid fa-truck-ramp-box"></i><small>{{ $ic['short'] }}</small></a>
    @else
        <span class="tc-ico tc-ico-none" title="{{ $ic['title'] }}"><i class="fa-solid fa-truck-ramp-box"></i><small>{{ $ic['short'] }}</small></span>
    @endif
@endforeach
