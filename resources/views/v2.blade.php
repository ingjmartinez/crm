@extends('app')

@push('head')
    @vite('resources/js/v2/app.js')
    @inertiaHead
@endpush

@section('content')
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="crm-vue-content" data-bs-theme="light">
                    @inertia
                </div>
            </div>
        </div>
    </div>
@endsection
