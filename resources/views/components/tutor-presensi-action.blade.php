<form class="tk-presensi-form" action="{{ $action }}" method="POST" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="latitude">
    <input type="hidden" name="longitude">
    <input type="hidden" name="akurasi">
    <div class="d-flex flex-wrap align-items-end gap-2">
        <div>
            <label class="form-label small mb-1">{{ $photoLabel }}</label>
            <input class="form-control form-control-sm" type="file" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment" required>
        </div>
        <button class="btn btn-primary btn-sm" type="submit">{{ $label }}</button>
    </div>
    <div class="tk-presensi-error" role="status"></div>
</form>
