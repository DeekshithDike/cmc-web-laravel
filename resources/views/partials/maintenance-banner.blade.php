@php
    $maintenanceDate = now('Asia/Singapore')->format('d M Y');
@endphp
<div class="cmc-maintenance-banner" role="status">
    <i class="ph ph-warning cmc-maintenance-icon" aria-hidden="true"></i>
    <div>
        <p class="cmc-maintenance-title">Scheduled maintenance</p>
        <p class="cmc-maintenance-copy">
            <strong>{{ $maintenanceDate }}, 2:30 AM – 5:30 AM Singapore time (12:00 AM – 3:00 AM IST)</strong>.
            There may be a short downtime during this time. If you face any issues, please try again after some time. Your wallet balance and funds will remain safe and unaffected.
        </p>
    </div>
</div>
