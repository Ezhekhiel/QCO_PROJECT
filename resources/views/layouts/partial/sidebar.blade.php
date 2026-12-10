<!--begin::Sidebar-->
<aside class="app-sidebar iot-dark-sidebar shadow" id="display_sidebar" data-bs-theme="dark">
    <!--begin::Sidebar Brand-->
    <div class="sidebar-brand">
        <!--begin::Brand Link-->
        <a href="{{ route('main') }}" class="brand-link">
            <!--begin::Brand Image-->
            <img src="{{ asset('assets/img/Logo PWI.png') }}" alt="PWI Logo"
                class="brand-image rounded-circle bg-white p-1 shadow-sm" />
            <!--end::Brand Image-->
            <!--begin::Brand Text-->
            <span class="brand-text fw-semibold">{{ \App\Support\FactoryContext::currentFactory()->short_name }}</span>
            <!--end::Brand Text-->
        </a>
        <!--end::Brand Link-->
    </div>
    <!--end::Sidebar Brand-->
    <!--begin::Sidebar Wrapper-->
    <div class="sidebar-wrapper">
        <nav class="mt-2">
            <!--begin::Sidebar Menu-->
            <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="navigation"
                aria-label="Main navigation" data-accordion="false" id="navigation">
                @auth
                    @php
                        $isMasterUser = Auth::user()->isMaster();
                        $sidebarDept = Auth::user()->department?->nama;
                    @endphp
                    <li class="nav-item">
                        <a href="#" class="nav-link">
                            <i class="nav-icon bi bi-hdd-network"></i>
                            <p>
                                <i>QCO (Quick Change Over)</i>
                                <i class="nav-arrow bi bi-chevron-right"></i>
                            </p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item">
                                <a href="{{ url('QCO') }}" class="nav-link">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Dashboard QCO</p>
                                </a>
                            </li>
                            @if ($isMasterUser || ($sidebarDept && $sidebarDept != 'PRODUCTION'))
                                <li class="nav-item">
                                    <a href="{{ url('QCO/Form') }}" class="nav-link">
                                        <i class="nav-icon bi bi-circle"></i>
                                        <p>Form QCO</p>
                                    </a>
                                </li>
                            @endif
                        </ul>
                    </li>
                    @if ($isMasterUser || $sidebarDept == 'LEAN')
                        <li class="nav-item">
                            <a href="#" class="nav-link">
                                <i class="nav-icon bi bi-person-fill"></i>
                                <p>
                                    <i>User</i>
                                    <i class="nav-arrow bi bi-chevron-right"></i>
                                </p>
                            </a>
                            <ul class="nav nav-treeview">
                                <li class="nav-item">
                                    <a href="{{ url('/register') }}" class="nav-link">
                                        <i class="nav-icon bi bi-circle"></i>
                                        <p>Register</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ url('departments') }}" class="nav-link">
                                        <i class="nav-icon bi bi-circle"></i>
                                        <p>Department</p>
                                    </a>
                                </li>
                                @if ((string) Auth::user()->nik === '187225')
                                    <li class="nav-item">
                                        <a href="{{ url('roles') }}" class="nav-link">
                                            <i class="nav-icon bi bi-circle"></i>
                                            <p>Roles</p>
                                        </a>
                                    </li>
                                @endif
                            </ul>
                        </li>

                        <li class="nav-item">
                            <a href="#" class="nav-link">
                                <i class="nav-icon bi bi-gear"></i>
                                <p>
                                    <i>Manage</i>
                                    <i class="nav-arrow bi bi-chevron-right"></i>
                                </p>
                            </a>
                            <ul class="nav nav-treeview">
                                <li class="nav-item">
                                    <a href="{{ url('/cell-info') }}" class="nav-link">
                                        <i class="nav-icon bi bi-circle"></i>
                                        <p>Cell Info</p>
                                    </a>
                                </li>
                            </ul>
                            <ul class="nav nav-treeview">
                                <li class="nav-item">
                                    <a href="{{ url('/QCO/List') }}" class="nav-link">
                                        <i class="nav-icon bi bi-circle"></i>
                                        <p>QCO Preparation List</p>
                                    </a>
                                </li>
                            </ul>
                            <ul class="nav nav-treeview">
                                <li class="nav-item">
                                    <a href="{{ url('/plan-master') }}" class="nav-link">
                                        <i class="nav-icon bi bi-circle"></i>
                                        <p>Upload Plan Master</p>
                                    </a>
                                </li>
                            </ul>
                            @if ($isMasterUser)
                                <ul class="nav nav-treeview">
                                    <li class="nav-item">
                                        <a href="{{ route('factories.index') }}" class="nav-link">
                                            <i class="nav-icon bi bi-buildings"></i>
                                            <p>Manage Factories</p>
                                        </a>
                                    </li>
                                </ul>
                            @endif
                            @if ((string) Auth::user()->nik === '187225')
                                <ul class="nav nav-treeview">
                                    <li class="nav-item">
                                        <a href="{{ route('whatsapp.index') }}" class="nav-link">
                                            <i class="nav-icon bi bi-whatsapp"></i>
                                            <p>WhatsApp Groups</p>
                                        </a>
                                    </li>
                                </ul>
                            @endif
                        </li>
                    @elseif ((string) Auth::user()->nik === '187225')
                        <li class="nav-item">
                            <a href="{{ route('whatsapp.index') }}" class="nav-link">
                                <i class="nav-icon bi bi-whatsapp"></i>
                                <p>WhatsApp Groups</p>
                            </a>
                        </li>
                    @endif
                @else
                    <li class="nav-item">
                        <a href="#" class="nav-link">
                            <i class="nav-icon bi bi-hdd-network"></i>
                            <p>
                                <i>QCO (Quick Change Over)</i>
                                <i class="nav-arrow bi bi-chevron-right"></i>
                            </p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item">
                                <a href="{{ url('QCO') }}" class="nav-link">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Dashboard QCO</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                @endauth

                <!--end::Sidebar Menu-->
            </ul>
        </nav>
    </div>
    <!--end::Sidebar Wrapper-->
</aside>
<!--end::Sidebar-->
