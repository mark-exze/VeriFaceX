@extends('layouts.admin')
@section('page-title', 'Student Barcode - VeriFaceX')
@section('header-section', 'User Management')
@section('header-page', 'Student Barcode')
@section('header-icon', 'ri-barcode-line')
@section('content')
<x-page-hero kicker="Student credential" title="{{ $student->full_name }}" summary="{{ $student->university_id }} · {{ $student->academicSection?->display_name ?? 'Academic section not assigned' }}" icon="ri-barcode-line" id="barcodePageTitle">
    <div class="barcode-actions">
        <a class="btn btn-primary" href="{{ route('admin.students.pdf417', $student) }}"><i class="ri-download-line"></i> Download PDF</a>
    </div>
</x-page-hero>

<section class="card barcode-preview-card" aria-labelledby="barcodePreviewTitle">
    <div class="card-header">
        <div>
            <h2 id="barcodePreviewTitle">PDF417 barcode preview</h2>
            <p>This barcode contains the University ID used by Camera A.</p>
        </div>
    </div>
    <div class="barcode-document-frame">
        <iframe src="{{ route('admin.students.pdf417.preview', $student) }}#toolbar=0&navpanes=0" title="PDF417 barcode for {{ $student->full_name }}"></iframe>
    </div>
    <p class="barcode-fallback">If the preview is unavailable in your browser, use <a href="{{ route('admin.students.pdf417', $student) }}">Download PDF</a>.</p>
</section>
@endsection
@section('extra-styles')
<style>
.barcode-actions{align-items:center;display:flex;gap:12px;justify-content:space-between;flex-wrap:wrap}.barcode-preview-card{max-width:980px}.barcode-preview-card .card-header p{color:#64748b;margin:5px 0 0}.barcode-document-frame{background:#e2e8f0;border-radius:14px;overflow:hidden;padding:18px}.barcode-document-frame iframe{background:#fff;border:0;border-radius:8px;display:block;height:500px;width:100%}.barcode-fallback{color:#64748b;font-size:.88rem;margin:14px 0 0}.barcode-fallback a{color:#047857;font-weight:700}@media(max-width:720px){.barcode-document-frame{padding:8px}.barcode-document-frame iframe{height:390px}}
</style>
@endsection
