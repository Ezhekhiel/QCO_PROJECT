<!--begin::Header-->
<nav class="app-header navbar navbar-expand bg-transparent" id="display_header">
    <!--begin::Container-->
    <div class="container-fluid">
        <!--begin::Start Navbar Links-->
        <ul class="navbar-nav">
            <li class="nav-item">
                <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button">
                    <i class="bi bi-list"></i>
                </a>
            </li>
            <li class="nav-item d-none d-md-block"><a href="{{ route('main') }}" class="nav-link">Home</a></li>
            <li class="nav-item d-none d-md-block"><a href="{{ url('QCO') }}" class="nav-link">QCO Dashboard</a></li>
        </ul>
        <!--end::Start Navbar Links-->
        <!--begin::End Navbar Links-->
        <ul class="navbar-nav ms-auto align-items-center gap-1">
            @php
                $navActiveFactory = \App\Support\FactoryContext::currentFactory();
                $navCanSwitchFactory = \App\Support\FactoryContext::canSwitch();
                $navFactories = \App\Support\FactoryContext::available();
            @endphp

            {{-- Active Factory Indicator / Master Switcher --}}
            <li class="nav-item dropdown me-2">
                @if ($navCanSwitchFactory)
                    <a href="#"
                        class="nav-link dropdown-toggle d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill border border-info border-opacity-50"
                        style="background: rgba(14, 165, 233, 0.14); color: #7dd3fc; font-size: 0.82rem; font-weight: 600;"
                        data-bs-toggle="dropdown" aria-expanded="false" title="Pilih Database Factory Aktif">
                        <i class="bi bi-buildings-fill text-info"></i>
                        <span>{{ $navActiveFactory->short_name }}</span>
                        <span class="badge bg-info text-dark" style="font-size: 0.68rem;">{{ $navActiveFactory->code }}</span>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end shadow border border-secondary border-opacity-25 p-2"
                        style="min-width: 240px; background: #0f172a;">
                        <div class="px-2 py-1 text-uppercase fw-bold" style="font-size: 0.68rem; color: #94a3b8; letter-spacing: 0.06em;">
                            Pilih Database Factory
                        </div>
                        <div class="dropdown-divider border-secondary border-opacity-25 my-1"></div>
                        @foreach ($navFactories as $fac)
                            @php $isCurrentFac = $fac->code === $navActiveFactory->code; @endphp
                            <form method="POST" action="{{ route('factory.switch') }}" class="m-0">
                                @csrf
                                <input type="hidden" name="factory_code" value="{{ $fac->code }}">
                                <button type="submit"
                                    class="dropdown-item rounded d-flex align-items-center justify-content-between py-2 px-2 {{ $isCurrentFac ? 'active bg-info bg-opacity-25 text-white' : 'text-light' }}">
                                    <div>
                                        <div class="fw-semibold" style="font-size: 0.84rem;">{{ $fac->short_name }}</div>
                                        <div style="font-size: 0.72rem; color: #94a3b8;">{{ $fac->name }}</div>
                                    </div>
                                    @if ($isCurrentFac)
                                        <i class="bi bi-check-circle-fill text-info ms-2"></i>
                                    @else
                                        <span class="badge bg-secondary bg-opacity-50 text-light ms-2" style="font-size: 0.68rem;">{{ $fac->code }}</span>
                                    @endif
                                </button>
                            </form>
                        @endforeach
                    </div>
                @else
                    <span class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill border border-secondary border-opacity-50"
                        style="background: rgba(148, 163, 184, 0.12); color: #cbd5e1; font-size: 0.82rem; font-weight: 600;"
                        title="Factory Akun Anda">
                        <i class="bi bi-building text-info"></i>
                        <span>{{ $navActiveFactory->short_name }}</span>
                        <span class="badge bg-secondary bg-opacity-75 text-white" style="font-size: 0.68rem;">{{ $navActiveFactory->code }}</span>
                    </span>
                @endif
            </li>

            {{-- Auth Menu --}}
            @guest

                <li class="nav-item">
                    <a href="{{ route('login') }}" class="btn btn-primary btn-sm rounded-pill px-3 me-2">

                        <i class="bi bi-box-arrow-in-right me-1"></i>
                        Login
                    </a>
                </li>

                <li class="nav-item">
                    <a href="{{ route('register') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">

                        <i class="bi bi-person-plus me-1"></i>
                        Register
                    </a>
                </li>

            @endguest


            @auth

                {{-- User Dropdown --}}
                <li class="nav-item dropdown user-menu">

                    <a href="#" class="nav-link dropdown-toggle d-flex align-items-center" data-bs-toggle="dropdown">

                        <img src="{{ Auth::user()->profilePhotoUrl() }}"
                            onerror="this.onerror=null;this.src='{{ asset('/assets/img/user2-160x160.jpg') }}';"
                            class="user-image rounded-circle shadow me-2" alt="User Image"
                            style="width:32px;height:32px;object-fit:cover;">

                        <span class="d-none d-md-inline">
                            {{ Auth::user()->name }}
                        </span>
                    </a>

                    <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-end">

                        {{-- Header --}}
                        <li class="user-header text-bg-primary">

                            <img src="{{ Auth::user()->profilePhotoUrl() }}"
                                onerror="this.onerror=null;this.src='{{ asset('/assets/img/user2-160x160.jpg') }}';"
                                class="rounded-circle shadow" alt="User Image" style="object-fit:cover;" />

                            <p>
                                {{ Auth::user()->name }}

                                <small>
                                    {{ Auth::user()->email }}
                                </small>
                            </p>
                        </li>

                        {{-- Footer --}}
                        <li class="user-footer d-flex flex-column gap-2">
                            <a href="{{ route('profile.edit') }}" class="btn btn-outline-info btn-sm w-100 fw-semibold">
                                <i class="bi bi-camera me-1"></i> Edit Photo &amp; Profil
                            </a>

                            <form action="{{ route('logout') }}" method="POST" class="d-grid m-0">

                                @csrf

                                <button type="submit" class="btn btn-danger btn-flat btn-sm">

                                    Logout
                                </button>

                            </form>

                        </li>

                    </ul>
                </li>

            @endauth


            {{-- Fullscreen --}}
            <li class="nav-item">
                <a class="nav-link" href="#" data-lte-toggle="fullscreen">
                    <i data-lte-icon="maximize" class="bi bi-arrows-fullscreen"></i>
                    <i data-lte-icon="minimize" class="bi bi-fullscreen-exit" style="display: none"></i>
                </a>
            </li>
            <li class="nav-item d-flex align-items-center ms-2">
                <button id="theme-toggle" class="btn btn-outline-secondary btn-sm">
                    <i id="theme-icon" class="bi bi-sun"></i>
                </button>
            </li>

        </ul>
        <!--end::End Navbar Links-->
    </div>
    <!--end::Container-->
</nav>
<!--end::Header-->
