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
                            ['label' => 'Earning Report', 'icon' => 'bi-cash-stack', 'url' => route('income-summary')],
                            ['label' => 'Expenses Report', 'icon' => 'bi-receipt-cutoff', 'url' => route('admin.expenses')],
                            ['label' => 'BTRC Report', 'icon' => 'bi-file-earmark-bar-graph', 'url' => route('ipilot.btrc')],
                            ['label' => 'Traffic Usage', 'icon' => 'bi-speedometer', 'url' => route('traffic-monitor')],
                            ['label' => 'Suspension Logs', 'icon' => 'bi-clock-history', 'url' => route('network-events')],
                        ]],
                        ['label' => 'Area', 'icon' => 'bi-geo-alt', 'id' => 'aixAreaMenu', 'children' => [
                            ['label' => 'Zone', 'icon' => 'bi-geo', 'url' => route('company-settings.area-zone-setup', ['tab' => 'zones'])],
                            ['label' => 'Sub Zone', 'icon' => 'bi-geo-alt', 'url' => route('company-settings.area-zone-setup', ['tab' => 'sub-zones'])],
                            ['label' => 'Area Editor', 'icon' => 'bi-map', 'url' => route('company-settings.area-zone-setup', ['tab' => 'areas'])],
                            ['label' => 'Live Network Map', 'icon' => 'bi-map-fill', 'url' => route('network-map')],
                        ]],
                        ['label' => 'Customers', 'icon' => 'bi-people', 'id' => 'aixCustomersMenu', 'children' => [
                            ['label' => 'Customer List', 'icon' => 'bi-people', 'url' => route('customers.index')],
                            ['label' => 'Smart Import', 'icon' => 'bi-file-earmark-arrow-up', 'url' => route('customer-bulk-import')],
                            ['label' => 'Unsynced Customer', 'icon' => 'bi-cloud-arrow-down', 'url' => route('mikrotik-server-import')],
                            ['label' => 'PPPOE', 'icon' => 'bi-person-vcard', 'url' => route('broadband-customers', ['type' => 'pppoe'])],
                            ['label' => 'Active PPPOE', 'icon' => 'bi-person-check', 'url' => route('broadband-online-customers', ['type' => 'pppoe'])],
                            ['label' => 'Static', 'icon' => 'bi-pc-display', 'url' => route('broadband-customers', ['type' => 'static'])],
                            ['label' => 'Active Static', 'icon' => 'bi-check-circle', 'url' => route('broadband-online-customers', ['type' => 'static'])],
                            ['label' => 'Hotspot', 'icon' => 'bi-wifi', 'url' => route('hotspot-customers')],
                            ['label' => 'Active Hotspot', 'icon' => 'bi-wifi', 'url' => route('hotspot-online-customers')],
                            ['label' => 'Generate Vouchers', 'icon' => 'bi-ticket-perforated', 'url' => route('hotspot-cards')],
                            ['label' => 'Generated Vouchers', 'icon' => 'bi-ticket-detailed', 'url' => route('customers.index', ['type' => 'voucher'])],
                            ['label' => 'PPTP', 'icon' => 'bi-shield-lock', 'url' => route('customers.index', ['type' => 'pptp'])],
                            ['label' => 'Active PPTP', 'icon' => 'bi-shield-check', 'url' => route('broadband-online-customers', ['type' => 'pptp'])],
                            ['label' => 'L2TP', 'icon' => 'bi-shield-lock-fill', 'url' => route('customers.index', ['type' => 'l2tp'])],
                            ['label' => 'Active L2TP', 'icon' => 'bi-shield-check', 'url' => route('broadband-online-customers', ['type' => 'l2tp'])],
                            ['label' => 'SSTP', 'icon' => 'bi-lock', 'url' => route('customers.index', ['type' => 'sstp'])],
                            ['label' => 'Active SSTP', 'icon' => 'bi-lock-fill', 'url' => route('broadband-online-customers', ['type' => 'sstp'])],
                            ['label' => 'Expired Customers', 'icon' => 'bi-person-x', 'url' => route('customers.index', ['type' => 'expired'])],
                            ['label' => 'Customer Identity', 'icon' => 'bi-person-badge', 'url' => route('support-center.kyc')],
                            ['label' => 'Packages', 'icon' => 'bi-box-seam', 'url' => route('package-list-setup')],
                            ['label' => 'Speed Boosters', 'icon' => 'bi-lightning-charge', 'url' => route('package-list-setup', ['tab' => 'boosters'])],
                        ]],
                        ['label' => 'Payments', 'icon' => 'bi-cash-stack', 'id' => 'aixPaymentsMenu', 'children' => [
                            ['label' => 'Payment Collection', 'icon' => 'bi-cash-coin', 'url' => route('payment-collection'), 'permission' => 'payment-collection'],
                            ['label' => 'Invoices', 'icon' => 'bi-receipt', 'url' => route('payment-invoice')],
                            ['label' => 'Manual Payment', 'icon' => 'bi-wallet2', 'url' => route('payment-submissions.index')],
                        ]],
                    ],
                ],
                [
                    'heading' => 'Support & Requests',
                    'items' => [
                        ['label' => 'Support', 'icon' => 'bi-headset', 'id' => 'aixSupportMenu', 'children' => [
                            ['label' => 'Tickets', 'icon' => 'bi-ticket-detailed', 'url' => route('admin-tickets')],
                            ['label' => 'Ticket Category', 'icon' => 'bi-tags', 'url' => route('support-center.settings')],
                            ['label' => 'Ticket Report', 'icon' => 'bi-clipboard-data', 'url' => route('support-center.tickets')],
                        ]],
                        ['label' => 'Connection Requests', 'icon' => 'bi-person-lines-fill', 'id' => 'aixConnectionRequestsMenu', 'children' => [
                            ['label' => 'All Requests', 'icon' => 'bi-inbox', 'url' => route('admin.purchase-requests')],
                            ['label' => 'Cities & States', 'icon' => 'bi-buildings', 'url' => route('company-settings.area-zone-setup')],
                            ['label' => 'Contact Requests', 'icon' => 'bi-person-lines-fill', 'url' => route('support-center.contact-inquiries')],
                        ]],
                    ],
                ],
                [
                    'heading' => 'Management',
                    'items' => [
                        ['label' => 'HR & Staff', 'icon' => 'bi-people-fill', 'id' => 'aixHrStaffMenu', 'children' => [
                            ['label' => 'Resellers', 'icon' => 'bi-shop', 'url' => route('admin.resellers.index')],
                            ['label' => 'Staffs', 'icon' => 'bi-people-fill', 'url' => route('staff-team')],
                            ['label' => 'Staff Payments', 'icon' => 'bi-cash-stack', 'url' => route('attendance-payroll')],
                            ['label' => 'Roles', 'icon' => 'bi-person-gear', 'url' => route('admin-roles')],
                            ['label' => 'Role Permissions', 'icon' => 'bi-shield-lock', 'url' => route('admin-roles')],
                        ]],
                        ['label' => 'Inventory', 'icon' => 'bi-box-seam', 'id' => 'aixInventoryMenu', 'children' => [
                            ['label' => 'Stock Management', 'icon' => 'bi-boxes', 'url' => route('xlink.stock-inventory')],
                            ['label' => 'Categories', 'icon' => 'bi-tags', 'url' => route('stock-inventory.categories')],
                        ]],
                        ['label' => 'Marketplace', 'icon' => 'bi-shop', 'id' => 'aixMarketplaceMenu', 'children' => [
                            ['label' => 'Hardware Exchange', 'icon' => 'bi-arrow-left-right', 'url' => route('stock-inventory.products')],
                            ['label' => 'My Postings', 'icon' => 'bi-card-list', 'url' => route('stock-inventory.assets')],
                            ['label' => 'Marketplace Inbox', 'icon' => 'bi-chat-dots', 'url' => route('communication-center.chat')],
                        ]],
                    ],
                ],
                [
                    'heading' => 'Marketing',
                    'items' => [
                        ['label' => 'SMS Manager', 'icon' => 'bi-megaphone', 'id' => 'aixSmsManagerMenu', 'children' => [
                            ['label' => 'Send SMS', 'icon' => 'bi-chat-square-text', 'url' => route('sms-service.send')],
                            ['label' => 'SMS Templates', 'icon' => 'bi-file-text', 'url' => route('sms-service.templates')],
                            ['label' => 'WhatsApp Templates', 'icon' => 'bi-whatsapp', 'url' => route('communication-center.whatsapp')],
                            ['label' => 'SMS History', 'icon' => 'bi-clock-history', 'url' => route('sms-service.reports')],
                            ['label' => 'App Notifications', 'icon' => 'bi-bell', 'url' => route('communication-center.notifications')],
                        ]],
                    ],
                ],
                [
                    'heading' => 'Network & Devices',
                    'items' => [
                        ['label' => 'Network Overview', 'icon' => 'bi-diagram-3', 'url' => route('network-inventory')],
                        ['label' => 'MikroTik', 'icon' => 'bi-router', 'id' => 'aixMikrotikMenu', 'children' => [
                            ['label' => 'Routers', 'icon' => 'bi-router', 'url' => route('mikrotik-sync')],
                            ['label' => 'Router Dashboards', 'icon' => 'bi-speedometer2', 'url' => route('network-inventory.mikrotik')],
                            ['label' => 'IP Pools', 'icon' => 'bi-diagram-3', 'url' => route('mikrotik-ip-setup')],
                            ['label' => 'Manage Hotspot', 'icon' => 'bi-wifi', 'url' => route('mikrotik-hotspot-manager')],
                            ['label' => 'Hotspot Captive Portal', 'icon' => 'bi-window', 'url' => route('hotspot-page-setup')],
                            ['label' => 'Address List', 'icon' => 'bi-list-ul', 'url' => route('mikrotik-firewall-setup')],
                            ['label' => 'Setup DHCP Server', 'icon' => 'bi-hdd-network', 'url' => route('mikrotik-ip-setup')],
                            ['label' => 'Upstream Manager', 'icon' => 'bi-diagram-2', 'url' => route('mikrotik-sync')],
                            ['label' => 'Gaming QoS Optimizer', 'icon' => 'bi-controller', 'url' => route('mikrotik-queue-setup')],
                        ]],
                        ['label' => 'OLT', 'icon' => 'bi-hdd-network', 'id' => 'aixOltMenu', 'children' => [
                            ['label' => 'Devices', 'icon' => 'bi-hdd-network', 'url' => route('network-inventory.olt')],
                            ['label' => 'ONUs', 'icon' => 'bi-diagram-3', 'url' => route('network-inventory.onu-management')],
                        ]],
                        ['label' => 'Switches', 'icon' => 'bi-ethernet', 'id' => 'aixSwitchesMenu', 'children' => [
                            ['label' => 'Switch Inventory', 'icon' => 'bi-ethernet', 'url' => route('network-inventory.devices', ['type' => 'switch'])],
                            ['label' => 'Bridge FDB', 'icon' => 'bi-diagram-2', 'url' => route('mikrotik-bridge-hosts')],
                        ]],
                        ['label' => 'Wi-Fi Routers', 'icon' => 'bi-wifi', 'id' => 'aixWifiRoutersMenu', 'children' => [
                            ['label' => 'Router Fleet', 'icon' => 'bi-router-fill', 'url' => route('network-inventory.access-points')],
                            ['label' => 'Setup Guides', 'icon' => 'bi-journal-bookmark', 'url' => route('mikrotik-pppoe-setup')],
                            ['label' => 'MikroTik Scripts', 'icon' => 'bi-code-slash', 'url' => route('mikrotik-backup-setup')],
                        ]],
                        ['label' => 'Nas', 'icon' => 'bi-hdd-stack', 'id' => 'aixNasMenu', 'children' => [
                            ['label' => 'Radius', 'icon' => 'bi-hdd-stack', 'url' => route('mikrotik-radius-setup')],
                            ['label' => 'Mikrotik to Radius Migration', 'icon' => 'bi-arrow-left-right', 'url' => route('mikrotik-radius-setup')],
                            ['label' => 'IP Pools', 'icon' => 'bi-diagram-3', 'url' => route('mikrotik-ip-setup')],
                        ]],
                        ['label' => 'Traffic Monitor', 'icon' => 'bi-activity', 'url' => route('traffic-monitor')],
                        ['label' => 'Events & Alerts', 'icon' => 'bi-bell', 'url' => route('network-events')],
                        ['label' => 'Health History', 'icon' => 'bi-clock-history', 'url' => route('network-inventory.health-history')],
                        ['label' => 'Fiber Mapping', 'icon' => 'bi-bezier2', 'url' => route('fiber-mapping')],
                        ['label' => 'Optical Audit', 'icon' => 'bi-bullseye', 'url' => route('optical-audit')],
                        ['label' => 'Device Watcher', 'icon' => 'bi-eye', 'url' => route('device-watcher')],
                        ['label' => 'Network Diagram', 'icon' => 'bi-diagram-3', 'url' => route('network-topology.designer')],
                        ['label' => 'Network Topology v2', 'icon' => 'bi-diagram-2', 'url' => route('network-topology.live')],
                    ],
                ],
                [
                    'heading' => 'System & Settings',
                    'items' => [
                        ['label' => 'Settings', 'icon' => 'bi-gear', 'id' => 'aixSettingsMenu', 'children' => [
                            ['label' => 'System Settings', 'icon' => 'bi-sliders', 'url' => route('xlink.system-settings')],
                            ['label' => 'Template Customizer', 'icon' => 'bi-palette', 'target' => 'aixTemplateCustomizer'],
                            ['label' => 'App Activation', 'icon' => 'bi-toggle-on', 'url' => route('mobile-app-activation')],
                            ['label' => 'Payment Gateways', 'icon' => 'bi-credit-card', 'url' => route('mobile-banking.gateways')],
                            ['label' => 'AI Assistant', 'icon' => 'bi-robot', 'url' => route('ai-engineer')],
                            ['label' => 'AI Voice Logs', 'icon' => 'bi-mic', 'url' => route('ai-engineer')],
                            ['label' => 'MFS SMS Log', 'icon' => 'bi-chat-left-text', 'url' => route('mobile-banking.logs')],
                        ]],
                        ['label' => 'Home Page Settings', 'icon' => 'bi-window', 'id' => 'aixHomePageSettingsMenu', 'children' => [
                            ['label' => 'Homepage Plans', 'icon' => 'bi-card-checklist', 'url' => route('package-list-setup')],
                            ['label' => 'Home Page', 'icon' => 'bi-house', 'url' => route('site-settings')],
                            ['label' => 'Coverage Zones', 'icon' => 'bi-broadcast-pin', 'url' => route('company-settings.area-zone-setup')],
                            ['label' => 'About Us', 'icon' => 'bi-info-circle', 'url' => route('site-settings')],
                            ['label' => 'Homepage Footer', 'icon' => 'bi-layout-text-window-reverse', 'url' => route('site-settings')],
                        ]],
                        ['label' => 'Activity Log', 'icon' => 'bi-journal-text', 'url' => route('admin.activity-logs')],
                        ['label' => 'Login Activity', 'icon' => 'bi-shield-check', 'url' => route('admin.login-logs')],
                        ['label' => 'Bug Report', 'icon' => 'bi-bug', 'url' => route('support-center.create-ticket')],
                        ['label' => 'Amexcess Support', 'icon' => 'bi-life-preserver', 'url' => route('xlink.billing-helpline')],
                    ],
                ],
            ];
            $aixSidebarPermissionMap = [
                'income-summary' => ['payment-collection-report'],
                'admin/expenses' => ['manage-expenses'],
                'traffic-monitor' => ['view-noc-network', 'network-inventory', 'mikrotik-setup'],
                'network-events' => ['network-inventory', 'mikrotik-setup'],
                'company-settings/area-zone-setup' => ['site-setup'],
                'network-map' => ['network-inventory', 'mikrotik-setup'],
                'customers' => ['view-customer', 'all-customer'],
                'customer-bulk-import' => ['create-customer'],
                'mikrotik-server/import' => ['mikrotik-setup'],
                'broadband/customers' => ['view-customer', 'all-customer'],
                'broadband/online-customers' => ['view-customer', 'all-customer'],
                'mikrotik-setup/hotspot-customers' => ['mikrotik-setup'],
                'mikrotik-setup/hotspot-online-customers' => ['mikrotik-setup'],
                'mikrotik-setup/hotspot-cards' => ['mikrotik-setup'],
                'support-center/kyc' => ['view-customer', 'all-customer'],
                'packages' => ['package-setup'],
                'payment-collection' => ['payment-collection'],
                'payment-invoice' => ['payment-collection-invoice'],
                'payment-submissions' => ['payment-submissions'],
                'support-tickets' => ['view-tickets', 'manage-tickets'],
                'support-center/settings' => ['site-setup'],
                'support-center/tickets' => ['view-tickets', 'manage-tickets'],
                'admin/purchase-requests' => ['manage-purchase-requests'],
                'support-center/contact-inquiries' => ['view-tickets', 'manage-tickets'],
                'admin/resellers' => ['manage-resellers'],
                'staff-team' => ['view-user'],
                'attendance-payroll' => ['view-user'],
                'admin-roles' => ['view-user-role'],
                'stock-inventory' => ['stock-inventory-view'],
                'stock-inventory/categories' => ['stock-inventory-view'],
                'stock-inventory/products' => ['stock-inventory-view'],
                'stock-inventory/assets' => ['stock-inventory-view'],
                'communication-center/chat' => ['view-tickets', 'manage-tickets'],
                'sms-service/send' => ['site-setup'],
                'sms-service/templates' => ['site-setup'],
                'communication-center/whatsapp' => ['view-tickets', 'manage-tickets'],
                'sms-service/reports' => ['site-setup'],
                'communication-center/notifications' => ['site-setup'],
                'network-inventory' => ['network-inventory', 'mikrotik-setup'],
                'mikrotik' => ['mikrotik-setup'],
                'network-inventory/mikrotik-management' => ['network-inventory', 'mikrotik-setup'],
                'mikrotik-setup/ip' => ['mikrotik-setup'],
                'mikrotik-setup/hotspot-manager' => ['mikrotik-setup'],
                'mikrotik-setup/hotspot-page-setup' => ['mikrotik-setup'],
                'mikrotik-setup/firewall' => ['mikrotik-setup'],
                'mikrotik-setup/queue' => ['mikrotik-setup'],
                'network-inventory/olt-management' => ['network-inventory', 'mikrotik-setup'],
                'network-inventory/onu-management' => ['network-inventory', 'mikrotik-setup'],
                'network-inventory/device/switch' => ['network-inventory', 'mikrotik-setup'],
                'mikrotik-bridge-hosts' => ['mikrotik-setup'],
                'network-inventory/access-point-management' => ['network-inventory', 'mikrotik-setup'],
                'mikrotik-setup/pppoe' => ['mikrotik-setup'],
                'mikrotik-setup/backup' => ['mikrotik-setup'],
                'mikrotik-setup/radius' => ['mikrotik-setup'],
                'network-inventory/health-history' => ['network-inventory', 'mikrotik-setup'],
                'fiber-mapping' => ['network-inventory', 'mikrotik-setup'],
                'optical-audit' => ['network-inventory', 'mikrotik-setup'],
                'device-watcher' => ['network-inventory', 'mikrotik-setup'],
                'network-topology/designer' => ['network-inventory', 'mikrotik-setup'],
                'network-topology/live' => ['network-inventory', 'mikrotik-setup'],
                'system-settings' => ['site-setup'],
                'settings/app-activation' => ['site-setup'],
                'mobile-banking/gateways' => ['site-setup'],
                'ai-engineer' => ['site-setup'],
                'mobile-banking/logs' => ['site-setup'],
                'site-settings' => ['site-setup'],
                'admin/activity-logs' => ['view-audit-logs'],
                'admin/login-logs' => ['view-audit-logs'],
                'support-center/tickets/create' => ['view-tickets', 'manage-tickets'],
                'billing-helpline' => ['view-tickets', 'manage-tickets'],
            ];
            $aixCanSeeSidebarEntry = function (array $entry) use ($aixSidebarPermissionMap) {
                $user = auth()->user();
                if (! $user || $user->hasRole('Super Admin')) {
                    return true;
                }

                $path = isset($entry['url']) ? parse_url($entry['url'], PHP_URL_PATH) : null;
                $path = is_string($path) ? trim($path, '/') : '';
                $query = isset($entry['url']) ? parse_url($entry['url'], PHP_URL_QUERY) : null;
                parse_str(is_string($query) ? $query : '', $queryParameters);

                if ($path === 'ipilot/btrc') {
                    return $user->hasAnyRole(['Super Admin', 'Admin', 'Manager']);
                }

                $permissions = $entry['permission'] ?? ($aixSidebarPermissionMap[$path] ?? null);
                if ($path === 'customers' && ($queryParameters['type'] ?? null) === 'voucher') {
                    $permissions = ['view-vouchers'];
                }

                if ($permissions === null && ($entry['target'] ?? null) === 'aixTemplateCustomizer') {
                    $permissions = ['site-setup'];
                }

                return $permissions === null ? $path === 'dashboard' : $user->hasAnyPermission((array) $permissions);
            };
            $aixFilterSidebarItems = function (array $items) use ($aixCanSeeSidebarEntry) {
                return collect($items)->map(function (array $item) use ($aixCanSeeSidebarEntry) {
                    if (! empty($item['children'])) {
                        $item['visible_children'] = collect($item['children'])
                            ->filter(fn (array $child) => $aixCanSeeSidebarEntry($child))
                            ->values();
                        $item['visible'] = $item['visible_children']->isNotEmpty();
                    } else {
                        $item['visible'] = $aixCanSeeSidebarEntry($item);
                    }

                    return $item;
                })->filter(fn (array $item) => $item['visible'])->values();
            };
        @endphp
        <ul class="navbar-nav flex-column mb-3" id="navbarVerticalNav">
            @foreach ($aixSidebarSections as $section)
                @php
                    $aixVisibleItems = $aixFilterSidebarItems($section['items']);
                @endphp
                @if ($aixVisibleItems->isNotEmpty())
                <li class="nav-item">
                    @if (!empty($section['heading']))
                        <div class="row navbar-vertical-label-wrapper mt-3 mb-2">
                            <div class="col-auto navbar-vertical-label">{{ __($section['heading']) }}</div>
                            <div class="col ps-0"><hr class="mb-0 navbar-vertical-divider" /></div>
                        </div>
                    @endif
                    @foreach ($aixVisibleItems as $item)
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
                                @foreach ($item['visible_children'] as $child)
                                    @if (empty($child['permission']) || auth()->user()->can($child['permission']))
                                        @if (!empty($child['target']))
                                            <li class="nav-item"><a class="nav-link" href="#{{ $child['target'] }}" data-bs-toggle="offcanvas" role="button" aria-controls="{{ $child['target'] }}"><span class="nav-link-icon"><i class="bi {{ $child['icon'] }}" aria-hidden="true"></i></span><span class="nav-link-text ps-1">{{ __($child['label']) }}</span></a></li>
                                        @else
                                            <li class="nav-item"><a wire:navigate.hover wire:current="active" class="nav-link" href="{{ $child['url'] }}"><span class="nav-link-icon"><i class="bi {{ $child['icon'] }}" aria-hidden="true"></i></span><span class="nav-link-text ps-1">{{ __($child['label']) }}</span></a></li>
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
                @endif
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