@if($changeRequest->dokumen_link)
    <a href="{{ $changeRequest->dokumen_link }}" target="_blank" rel="noopener noreferrer" title="{{ $changeRequest->dokumen_link }}"
       class="d-inline-flex align-items-center gap-2 mt-2" style="color: #0369A1; font-size: 0.82rem; font-weight: 600;">
        <i class="bi bi-link-45deg"></i><span>Buka tautan Google Drive</span>
    </a>
@endif
