@if (auth()->check() && auth()->user()->hasRole('Reseller') && auth()->user()->reseller?->isMacPanel())
    <ul class="navbar-nav flex-column mb-3">
        <li class="nav-item"><div class="row navbar-vertical-label-wrapper mt-3 mb-2"><div class="col-auto navbar-vertical-label">{{ __('MAC Reseller Panel') }}</div><div class="col ps-0"><hr class="mb-0 navbar-vertical-divider" /></div></div></li>
        <li class="nav-item"><a wire:navigate.hover wire:current="active" class="nav-link" href="{{ route('mac-reseller.dashboard') }}"><span class="nav-link-icon"><i class="bi bi-speedometer2"></i></span><span class="nav-link-text ps-1">{{ __('Dashboard') }}</span></a></li>
        <li class="nav-item"><a wire:navigate.hover wire:current.exact="active" class="nav-link" href="{{ route('mac-reseller.customers.index') }}"><span class="nav-link-icon"><i class="bi bi-people-fill"></i></span><span class="nav-link-text ps-1">{{ __('My Clients') }}</span></a></li>
        <li class="nav-item"><a wire:navigate.hover wire:current="active" class="nav-link" href="{{ route('mac-reseller.customers.create') }}"><span class="nav-link-icon"><i class="bi bi-person-plus-fill"></i></span><span class="nav-link-text ps-1">{{ __('Add Client') }}</span></a></li>
    </ul>
@else
@if (auth()->user()->roles()->exists() || auth()->user()->permissions()->exists())
    @if (auth()->user()->hasRole('Reseller'))
        <ul class="navbar-nav flex-column mb-3" id="navbarVerticalNav">

            {{-- ── Dashboard (always visible) ── --}}
            <li class="nav-item">
                <div class="row navbar-vertical-label-wrapper mt-3 mb-2">
                    <div class="col-auto navbar-vertical-label">{{ __('Reseller Panel') }}</div>
                    <div class="col ps-0">
                        <hr class="mb-0 navbar-vertical-divider" />
                    </div>
                </div>
                <a wire:navigate.hover wire:current="active" class="nav-link" href="{{ route('reseller.dashboard') }}"
                    role="button">
                    <div class="d-flex align-items-center">
                        <span class="nav-link-icon"><i class="bi bi-speedometer2 me-2"></i></span>
                        <span class="nav-link-text ps-1">{{ __('Dashboard') }}</span>
                    </div>
                </a>
            </li>

            {{-- ── Customers ── --}}
            @canany(['view-customer', 'create-customer', 'edit-customer', 'delete-customer'])
                <li class="nav-item">
                    <div class="row navbar-vertical-label-wrapper mt-3 mb-2">
                        <div class="col-auto navbar-vertical-label">{{ __('Customers') }}</div>
                        <div class="col ps-0">
                            <hr class="mb-0 navbar-vertical-divider" />
                        </div>
                    </div>
                    <a wire:navigate.hover wire:current.exact="active" class="nav-link"
                        href="{{ route('reseller.customers.index') }}" role="button">
                        <div class="d-flex align-items-center">
                            <span class="nav-link-icon"><i class="bi bi-people-fill"></i></span>
                            <span class="nav-link-text ps-1">{{ __('Customer List') }}</span>
                        </div>
                    </a>
                    @can('create-customer')
                        <a wire:navigate.hover wire:current="active" class="nav-link"
                            href="{{ route('reseller.customers.create') }}" role="button">
                            <div class="d-flex align-items-center">
                                <span class="nav-link-icon"><i class="bi bi-person-fill-add"></i></span>
                                <span class="nav-link-text ps-1">{{ __('New Customer') }}</span>
                            </div>
                        </a>
                    @endcan
                </li>
            @endcanany

            {{-- ── Billing & Payments ── --}}
            @canany(['payment-collection', 'payment-submissions', 'payment-collection-edit', 'payment-collection-invoice', 'payment-history',
                'payment-collection-report', 'collection-list', 'without-collection-list', 'amount-collection'])
                <li class="nav-item">
                    <div class="row navbar-vertical-label-wrapper mt-3 mb-2">
                        <div class="col-auto navbar-vertical-label">{{ __('Billing') }}</div>
                        <div class="col ps-0">
                            <hr class="mb-0 navbar-vertical-divider" />
                        </div>
                    </div>
                    @can('payment-collection')
                        <a wire:navigate.hover wire:current="active" class="nav-link" href="{{ route('payment-collection') }}"
                            role="button">
                            <div class="d-flex align-items-center">
                                <span class="nav-link-icon"><i class="bi bi-cash-coin"></i></span>
                                <span class="nav-link-text ps-1">{{ __('Payment Collection') }}</span>
                            </div>
                        </a>
                    @endcan
@can('payment-submissions')
    <a wire:navigate.hover wire:current="active" class="nav-link" href="{{ route('payment-submissions.index') }}"
                            role="button">
                            <div class="d-flex align-items-center">
                                <span class="nav-link-icon"><i class="bi bi-cash-coin"></i></span>
                                <span class="nav-link-text ps-1">{{ __('Manual Payment Submission') }}</span>
                            </div>
                        </a>
@endcan
                    @can('payment-collection-edit')
                        <a wire:navigate.hover wire:current="active" class="nav-link" href="{{ route('collection-edit') }}"
                            role="button">
                            <div class="d-flex align-items-center">
                                <span class="nav-link-icon"><i class="bi bi-pencil-square"></i></span>
                                <span class="nav-link-text ps-1">{{ __('Collection Edit') }}</span>
                            </div>
                        </a>
                    @endcan
                    @can('payment-collection-invoice')
                        <a wire:navigate.hover wire:current="active" class="nav-link" href="{{ route('payment-invoice') }}"
                            role="button">
                            <div class="d-flex align-items-center">
                                <span class="nav-link-icon"><i class="bi bi-receipt"></i></span>
                                <span class="nav-link-text ps-1">{{ __('Payment Invoice') }}</span>
                            </div>
                        </a>
                    @endcan
                    @canany(['payment-collection-report', 'collection-list', 'without-collection-list',
                        'amount-collection'])
                        <a wire:navigate.hover wire:current="active" class="nav-link"
                            href="{{ route('collection-report.index') }}" role="button">
                            <div class="d-flex align-items-center">
                                <span class="nav-link-icon"><i class="bi bi-bar-chart-line"></i></span>
                                <span class="nav-link-text ps-1">{{ __('Collection Report') }}</span>
                            </div>
                        </a>
                    @endcanany
                </li>
            @endcanany

            {{-- ── Wallet & Vouchers (always visible to all resellers) ── --}}
            <li class="nav-item">
                <div class="row navbar-vertical-label-wrapper mt-3 mb-2">
                    <div class="col-auto navbar-vertical-label">{{ __('My Account') }}</div>
                    <div class="col ps-0">
                        <hr class="mb-0 navbar-vertical-divider" />
                    </div>
                </div>
                <a wire:navigate.hover wire:current="active" class="nav-link"
                    href="{{ route('reseller.wallet.index') }}" role="button">
                    <div class="d-flex align-items-center">
                        <span class="nav-link-icon"><i class="bi bi-wallet2"></i></span>
                        <span class="nav-link-text ps-1">{{ __('Wallet & Earnings') }}</span>
                    </div>
                </a>
                <a wire:navigate.hover wire:current="active" class="nav-link"
                    href="{{ route('reseller.vouchers.index') }}" role="button">
                    <div class="d-flex align-items-center">
                        <span class="nav-link-icon"><i class="bi bi-ticket-perforated-fill"></i></span>
                        <span class="nav-link-text ps-1">{{ __('Vouchers') }}</span>
                    </div>
                </a>
            </li>

            {{-- ── Setup & Access ── --}}
            @canany(['package-setup'])
                <li class="nav-item">
                    <div class="row navbar-vertical-label-wrapper mt-3 mb-2">
                        <div class="col-auto navbar-vertical-label">{{ __('Setup') }}</div>
                        <div class="col ps-0">
                            <hr class="mb-0 navbar-vertical-divider" />
                        </div>
                    </div>
                    @can('package-setup')
                        <a wire:navigate.hover wire:current="active" class="nav-link"
                            href="{{ route('reseller.packages.index') }}" role="button">
                            <div class="d-flex align-items-center">
                                <span class="nav-link-icon"><i class="bi bi-box2"></i></span>
                                <span class="nav-link-text ps-1">{{ __('Packages') }}</span>
                            </div>
                        </a>
                    @endcan
                </li>
            @endcanany

        </ul>
    @else
        @php
            $aixSidebarSections = [
                [
                    'heading' => 'Overview',
                    'items' => [
                        ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'url' => route('dashboard')],
                    ],
                ],
                [
                    'items' => [
                        ['label' => 'Reports', 'icon' => 'bi-bar-chart-line', 'id' => 'aixReportsMenu', 'children' => [
                            ['label' => 'Earning Report', 'url' => route('income-summary')],
                            ['label' => 'Expenses Report', 'url' => route('admin.expenses')],
                            ['label' => 'BTRC Report', 'url' => route('ipilot.btrc')],
                            ['label' => 'Traffic Usage', 'url' => route('traffic-monitor')],
                            ['label' => 'Suspension Logs', 'url' => route('network-events')],
                        ]],
                        ['label' => 'Area', 'icon' => 'bi-geo-alt', 'id' => 'aixAreaMenu', 'children' => [
                            ['label' => 'Zone', 'url' => route('company-settings.area-zone-setup', ['tab' => 'zones'])],
                            ['label' => 'Sub Zone', 'url' => route('company-settings.area-zone-setup', ['tab' => 'sub-zones'])],
                            ['label' => 'Area Editor', 'url' => route('company-settings.area-zone-setup', ['tab' => 'areas'])],
                            ['label' => 'Live Network Map', 'url' => route('network-map')],
                        ]],
                        ['label' => 'Customers', 'icon' => 'bi-people', 'id' => 'aixCustomersMenu', 'children' => [
                            ['label' => 'Customer List', 'url' => route('customers.index')],
                            ['label' => 'Smart Import', 'url' => route('customer-bulk-import')],
                            ['label' => 'Unsynced Customer', 'url' => route('mikrotik-server-import')],
                            ['label' => 'PPPOE', 'url' => route('broadband-customers', ['type' => 'pppoe'])],
                            ['label' => 'Active PPPOE', 'url' => route('broadband-online-customers', ['type' => 'pppoe'])],
                            ['label' => 'Static', 'url' => route('broadband-customers', ['type' => 'static'])],
                            ['label' => 'Active Static', 'url' => route('broadband-online-customers', ['type' => 'static'])],
                            ['label' => 'Hotspot', 'url' => route('hotspot-customers')],
                            ['label' => 'Active Hotspot', 'url' => route('hotspot-online-customers')],
                            ['label' => 'Generate Vouchers', 'url' => route('hotspot-cards')],
                            ['label' => 'Generated Vouchers', 'url' => route('customers.index', ['type' => 'voucher'])],
                            ['label' => 'PPTP', 'url' => route('customers.index', ['type' => 'pptp'])],
                            ['label' => 'Active PPTP', 'url' => route('broadband-online-customers', ['type' => 'pptp'])],
                            ['label' => 'L2TP', 'url' => route('customers.index', ['type' => 'l2tp'])],
                            ['label' => 'Active L2TP', 'url' => route('broadband-online-customers', ['type' => 'l2tp'])],
                            ['label' => 'SSTP', 'url' => route('customers.index', ['type' => 'sstp'])],
                            ['label' => 'Active SSTP', 'url' => route('broadband-online-customers', ['type' => 'sstp'])],
                            ['label' => 'Expired Customers', 'url' => route('customers.index', ['type' => 'expired'])],
                            ['label' => 'Customer Identity', 'url' => route('support-center.kyc')],
                            ['label' => 'Packages', 'url' => route('package-list-setup')],
                            ['label' => 'Speed Boosters', 'url' => route('package-list-setup', ['tab' => 'boosters'])],
                        ]],
                        ['label' => 'Payments', 'icon' => 'bi-cash-stack', 'id' => 'aixPaymentsMenu', 'children' => [
                            ['label' => 'Payment Collection', 'url' => route('payment-collection'), 'permission' => 'payment-collection'],
                            ['label' => 'Invoices', 'url' => route('payment-invoice')],
                            ['label' => 'Manual Payment', 'url' => route('payment-submissions.index')],
                        ]],
                    ],
                ],
                [
                    'heading' => 'Support & Requests',
                    'items' => [
                        ['label' => 'Support', 'icon' => 'bi-headset', 'id' => 'aixSupportMenu', 'children' => [
                            ['label' => 'Tickets', 'url' => route('admin-tickets')],
                            ['label' => 'Ticket Category', 'url' => route('support-center.settings')],
                            ['label' => 'Ticket Report', 'url' => route('support-center.tickets')],
                        ]],
                        ['label' => 'Connection Requests', 'icon' => 'bi-person-lines-fill', 'id' => 'aixConnectionRequestsMenu', 'children' => [
                            ['label' => 'All Requests', 'url' => route('admin.purchase-requests')],
                            ['label' => 'Cities & States', 'url' => route('company-settings.area-zone-setup')],
                            ['label' => 'Contact Requests', 'url' => route('support-center.contact-inquiries')],
                        ]],
                    ],
                ],
                [
                    'heading' => 'Management',
                    'items' => [
                        ['label' => 'HR & Staff', 'icon' => 'bi-people-fill', 'id' => 'aixHrStaffMenu', 'children' => [
                            ['label' => 'Resellers', 'url' => route('admin.resellers.index')],
                            ['label' => 'Staffs', 'url' => route('staff-team')],
                            ['label' => 'Staff Payments', 'url' => route('attendance-payroll')],
                            ['label' => 'Roles', 'url' => route('admin-roles')],
                            ['label' => 'Role Permissions', 'url' => route('admin-roles')],
                        ]],
                        ['label' => 'Inventory', 'icon' => 'bi-box-seam', 'id' => 'aixInventoryMenu', 'children' => [
                            ['label' => 'Stock Management', 'url' => route('xlink.stock-inventory')],
                            ['label' => 'Categories', 'url' => route('stock-inventory.categories')],
                        ]],
                        ['label' => 'Marketplace', 'icon' => 'bi-shop', 'id' => 'aixMarketplaceMenu', 'children' => [
                            ['label' => 'Hardware Exchange', 'url' => route('stock-inventory.products')],
                            ['label' => 'My Postings', 'url' => route('stock-inventory.assets')],
                            ['label' => 'Marketplace Inbox', 'url' => route('communication-center.chat')],
                        ]],
                    ],
                ],
                [
                    'heading' => 'Marketing',
                    'items' => [
                        ['label' => 'SMS Manager', 'icon' => 'bi-megaphone', 'id' => 'aixSmsManagerMenu', 'children' => [
                            ['label' => 'Send SMS', 'url' => route('sms-service.send')],
                            ['label' => 'SMS Templates', 'url' => route('sms-service.templates')],
                            ['label' => 'WhatsApp Templates', 'url' => route('communication-center.whatsapp')],
                            ['label' => 'SMS History', 'url' => route('sms-service.reports')],
                            ['label' => 'App Notifications', 'url' => route('communication-center.notifications')],
                        ]],
                    ],
                ],
                [
                    'heading' => 'Network & Devices',
                    'items' => [
                        ['label' => 'MikroTik', 'icon' => 'bi-router', 'id' => 'aixMikrotikMenu', 'children' => [
                            ['label' => 'Routers', 'url' => route('mikrotik-sync')],
                            ['label' => 'IP Pools', 'url' => route('mikrotik-ip-setup')],
                            ['label' => 'Manage Hotspot', 'url' => route('mikrotik-hotspot-manager')],
                            ['label' => 'Hotspot Captive Portal', 'url' => route('hotspot-page-setup')],
                            ['label' => 'Address List', 'url' => route('mikrotik-firewall-setup')],
                            ['label' => 'Setup DHCP Server', 'url' => route('mikrotik-ip-setup')],
                            ['label' => 'Upstream Manager', 'url' => route('mikrotik-sync')],
                            ['label' => 'Gaming QoS Optimizer', 'url' => route('mikrotik-queue-setup')],
                        ]],
                        ['label' => 'OLT', 'icon' => 'bi-hdd-network', 'id' => 'aixOltMenu', 'children' => [
                            ['label' => 'Devices', 'url' => route('network-inventory.olt')],
                            ['label' => 'ONUs', 'url' => route('network-inventory.onu-management')],
                        ]],
                        ['label' => 'Wi-Fi Routers', 'icon' => 'bi-wifi', 'id' => 'aixWifiRoutersMenu', 'children' => [
                            ['label' => 'Router Fleet', 'url' => route('network-inventory.access-points')],
                            ['label' => 'Setup Guides', 'url' => route('mikrotik-pppoe-setup')],
                            ['label' => 'MikroTik Scripts', 'url' => route('mikrotik-backup-setup')],
                        ]],
                        ['label' => 'Nas', 'icon' => 'bi-hdd-stack', 'id' => 'aixNasMenu', 'children' => [
                            ['label' => 'Radius', 'url' => route('mikrotik-radius-setup')],
                            ['label' => 'Mikrotik to Radius Migration', 'url' => route('mikrotik-radius-setup')],
                            ['label' => 'IP Pools', 'url' => route('mikrotik-ip-setup')],
                        ]],
                        ['label' => 'Network Diagram', 'icon' => 'bi-diagram-3', 'url' => route('network-topology.designer')],
                        ['label' => 'Network Topology v2', 'icon' => 'bi-diagram-2', 'url' => route('network-topology.live')],
                    ],
                ],
                [
                    'heading' => 'System & Settings',
                    'items' => [
                        ['label' => 'Settings', 'icon' => 'bi-gear', 'id' => 'aixSettingsMenu', 'children' => [
                            ['label' => 'System Settings', 'url' => route('xlink.system-settings')],
                            ['label' => 'Template Customizer', 'target' => 'aixTemplateCustomizer'],
                            ['label' => 'App Activation', 'url' => route('site-settings')],
                            ['label' => 'Payment Gateways', 'url' => route('mobile-banking.gateways')],
                            ['label' => 'AI Assistant', 'url' => route('ai-engineer')],
                            ['label' => 'AI Voice Logs', 'url' => route('ai-engineer')],
                            ['label' => 'MFS SMS Log', 'url' => route('mobile-banking.logs')],
                        ]],
                        ['label' => 'Home Page Settings', 'icon' => 'bi-window', 'id' => 'aixHomePageSettingsMenu', 'children' => [
                            ['label' => 'Homepage Plans', 'url' => route('package-list-setup')],
                            ['label' => 'Home Page', 'url' => route('site-settings')],
                            ['label' => 'Coverage Zones', 'url' => route('company-settings.area-zone-setup')],
                            ['label' => 'About Us', 'url' => route('site-settings')],
                            ['label' => 'Homepage Footer', 'url' => route('site-settings')],
                        ]],
                        ['label' => 'Activity Log', 'icon' => 'bi-journal-text', 'url' => route('admin.activity-logs')],
                        ['label' => 'Login Activity', 'icon' => 'bi-shield-check', 'url' => route('admin.login-logs')],
                        ['label' => 'Bug Report', 'icon' => 'bi-bug', 'url' => route('support-center.create-ticket')],
                        ['label' => 'Amexcess Support', 'icon' => 'bi-life-preserver', 'url' => route('xlink.billing-helpline')],
                    ],
                ],
            ];
        @endphp
        <ul class="navbar-nav flex-column mb-3" id="navbarVerticalNav">
            @foreach ($aixSidebarSections as $section)
                <li class="nav-item">
                    @if (!empty($section['heading']))
                        <div class="row navbar-vertical-label-wrapper mt-3 mb-2">
                            <div class="col-auto navbar-vertical-label">{{ __($section['heading']) }}</div>
                            <div class="col ps-0"><hr class="mb-0 navbar-vertical-divider" /></div>
                        </div>
                    @endif
                    @foreach ($section['items'] as $item)
                        @if (!empty($item['target']))
                            <a class="nav-link" href="#{{ $item['target'] }}" data-bs-toggle="offcanvas" role="button" aria-controls="{{ $item['target'] }}">
                                <div class="d-flex align-items-center"><span class="nav-link-icon"><i class="bi {{ $item['icon'] }}"></i></span><span class="nav-link-text ps-1">{{ __($item['label']) }}</span></div>
                                <span class="d-block small text-muted ps-4">{{ __($item['description']) }}</span>
                            </a>
                        @elseif (!empty($item['children']))
                            <a class="nav-link dropdown-indicator collapsed" href="#{{ $item['id'] }}" role="button" data-bs-toggle="collapse" aria-expanded="false" aria-controls="{{ $item['id'] }}">
                                <div class="d-flex align-items-center"><span class="nav-link-icon"><i class="bi {{ $item['icon'] }}"></i></span><span class="nav-link-text ps-1">{{ __($item['label']) }}</span></div>
                            </a>
                            <ul class="nav collapse" id="{{ $item['id'] }}">
                                @foreach ($item['children'] as $child)
                                    @if (empty($child['permission']) || auth()->user()->can($child['permission']))
                                        @if (!empty($child['target']))
                                            <li class="nav-item"><a class="nav-link" href="#{{ $child['target'] }}" data-bs-toggle="offcanvas" role="button" aria-controls="{{ $child['target'] }}"><span class="nav-link-text ps-1">{{ __($child['label']) }}</span></a></li>
                                        @else
                                            <li class="nav-item"><a wire:navigate.hover wire:current="active" class="nav-link" href="{{ $child['url'] }}"><span class="nav-link-text ps-1">{{ __($child['label']) }}</span></a></li>
                                        @endif
                                    @endif
                                @endforeach
                            </ul>
                        @else
                            <a wire:navigate.hover wire:current="active" class="nav-link" href="{{ $item['url'] }}">
                                <div class="d-flex align-items-center"><span class="nav-link-icon"><i class="bi {{ $item['icon'] }}"></i></span><span class="nav-link-text ps-1">{{ __($item['label']) }}</span></div>
                            </a>
                        @endif
                    @endforeach
                </li>
            @endforeach
        </ul>
    @endif
@else
    <ul class="navbar-nav flex-column mb-3" id="navbarVerticalNav">
        <li class="nav-item">
            <div class="row navbar-vertical-label-wrapper mt-3 mb-2">
                <div class="col-auto navbar-vertical-label">{{ __('Account') }}</div>
                <div class="col ps-0">
                    <hr class="mb-0 navbar-vertical-divider" />
                </div>
            </div>
            <a wire:navigate.hover wire:current="active" class="nav-link" href="{{ route('profile.show') }}"
                role="button">
                <div class="d-flex align-items-center">
                    <span class="nav-link-icon"><i class="bi bi-person-fill"></i></span>
                    <span class="nav-link-text ps-1">{{ __('Profile') }}</span>
                </div>
            </a>
        </li>
    </ul>
@endif

@endif
