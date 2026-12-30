<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora Mobile & Laptop - Admin Panel</title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    @stack('styles')
</head>
<body class="bg-light">

<div class="d-flex">

    {{-- Sidebar --}}
    @include('admin.layouts.sidebar')

    <div class="flex-grow-1">

        {{-- Navbar --}}
        @include('admin.layouts.navbar')

        <main class="container-fluid p-4">
            @yield('content')
        </main>

        {{-- Footer --}}
        @include('admin.layouts.footer')

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js"></script>

@stack('scripts')

</body>
</html>