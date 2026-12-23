import { useEffect, useState, type ReactNode } from 'react';
import { Button, Column, Row, Text, TextInput, useNativeState } from '@expo/ui';
import * as Crypto from 'expo-crypto';
import { SupportVoiceCall } from './support-voice-call';

type ApiObject = Record<string, any>;
type Palette = {
  background: string;
  card: string;
  text: string;
  heading: string;
  muted: string;
  border: string;
  blue: string;
  green: string;
  red: string;
  input: string;
};
type ApiRequestOptions = {
  method?: string;
  body?: ApiObject;
  token?: string;
  basicAuth?: { username: string; password: string } | null;
  baseUrl?: string;
};
type ApiRequest = (path: string, options?: ApiRequestOptions) => Promise<ApiObject>;
type AdminPage =
  | 'home'
  | 'customers'
  | 'customerDetail'
  | 'billing'
  | 'packageRequests'
  | 'collections'
  | 'mikrotik'
  | 'olts'
  | 'onus'
  | 'networkEvents'
  | 'networkEventDetail'
  | 'support'
  | 'tickets'
  | 'ticket'
  | 'callHistory';

type Props = {
  token: string;
  dashboard: ApiObject;
  canCollectPayments: boolean;
  canReadPaymentHistory: boolean;
  canReadCustomers: boolean;
  canReadPackageRequests: boolean;
  canManagePackageRequests: boolean;
  canReadNetwork: boolean;
  supportOnly: boolean;
  palette: Palette;
  apiRequest: ApiRequest;
  onRefresh: () => void;
  onSignOut: () => void;
};

export function AdminDashboard({ token, dashboard, canCollectPayments, canReadPaymentHistory, canReadCustomers, canReadPackageRequests, canManagePackageRequests, canReadNetwork, supportOnly, palette, apiRequest, onRefresh, onSignOut }: Props) {
  const [page, setPage] = useState<AdminPage>('home');
  const [busy, setBusy] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [customersResponse, setCustomersResponse] = useState<ApiObject | null>(null);
  const [selectedCustomer, setSelectedCustomer] = useState<ApiObject | null>(null);
  const [customerTraffic, setCustomerTraffic] = useState<ApiObject | null>(null);
  const [customerTrafficPolling, setCustomerTrafficPolling] = useState(false);
  const [collectionResponse, setCollectionResponse] = useState<ApiObject | null>(null);
  const [collectionNotice, setCollectionNotice] = useState('');
  const [collectionPreview, setCollectionPreview] = useState<ApiObject | null>(null);
  const [collectionAttemptKey, setCollectionAttemptKey] = useState(() => Crypto.randomUUID());
  const [packageRequests, setPackageRequests] = useState<ApiObject[]>([]);
  const [routers, setRouters] = useState<ApiObject[]>(dashboard.routers ?? []);
  const [olts, setOlts] = useState<ApiObject[]>(dashboard.olts ?? []);
  const [onus, setOnus] = useState<ApiObject[]>(dashboard.onus ?? []);
  const [networkEvents, setNetworkEvents] = useState<ApiObject[]>([]);
  const [networkEventStats, setNetworkEventStats] = useState<ApiObject>({});
  const [networkEventFilter, setNetworkEventFilter] = useState<'active' | 'resolved' | 'all'>('active');
  const [selectedNetworkEvent, setSelectedNetworkEvent] = useState<ApiObject | null>(null);
  const [networkTraffic, setNetworkTraffic] = useState<ApiObject | null>(null);
  const [supportOverview, setSupportOverview] = useState<ApiObject | null>(null);
  const [incomingCalls, setIncomingCalls] = useState<ApiObject[]>([]);
  const [activeCallId, setActiveCallId] = useState<number | null>(null);
  const [pendingCallId, setPendingCallId] = useState<number | null>(null);
  const [callNotice, setCallNotice] = useState('');
  const [tickets, setTickets] = useState<ApiObject[]>([]);
  const [selectedTicket, setSelectedTicket] = useState<ApiObject | null>(null);
  const [ticketMessages, setTicketMessages] = useState<ApiObject[]>([]);
  const [diagnostics, setDiagnostics] = useState<Record<string, ApiObject>>({});
  const customerSearch = useNativeState('');
  const onuSearch = useNativeState('');
  const onuStatus = useNativeState('');
  const onuOptical = useNativeState('');
  const onuPon = useNativeState('');
  const ticketMessage = useNativeState('');
  const collectionCustomerId = useNativeState('');
  const [collectionCustomerIdValue, setCollectionCustomerIdValue] = useState('');
  const collectionAmount = useNativeState('');
  const collectionMethod = useNativeState('cash');
  const collectionDate = useNativeState(new Date().toLocaleString('sv-SE').replace('T', ' '));
  const collectionExpiry = useNativeState('');
  const collectionReference = useNativeState('');
  const collectionNotes = useNativeState('');

  const request = (path: string, options: ApiRequestOptions = {}) =>
    apiRequest(path, { ...options, token });

  const reportError = (error: unknown, fallback: string) => {
    setErrorMessage(error instanceof Error ? error.message : fallback);
  };

  const card = (children: ReactNode, key?: string | number) => (
    <Column
      key={key}
      spacing={8}
      style={{
        width: '100%',
        padding: 16,
        backgroundColor: palette.card,
        borderRadius: 16,
        borderWidth: 1,
        borderColor: palette.border,
      }}
    >
      {children}
    </Column>
  );

  const heading = (value: string) => (
    <Text textStyle={{ color: palette.heading, fontSize: 20, fontWeight: '800' }}>{value}</Text>
  );

  const caption = (value: string) => (
    <Text textStyle={{ color: palette.muted, fontSize: 12, fontWeight: '800' }}>{value}</Text>
  );

  const metric = (label: string, value: string, highlight = false) => (
    <Row alignment="center" spacing={10} style={{ width: '100%', paddingVertical: 6 }}>
      <Text style={{ width: '48%' }} textStyle={{ color: palette.muted, fontSize: 13 }}>{label}</Text>
      <Text
        style={{ width: '52%' }}
        textStyle={{
          color: highlight ? palette.red : palette.heading,
          fontSize: 14,
          fontWeight: '700',
          textAlign: 'right',
        }}
      >
        {value || '—'}
      </Text>
    </Row>
  );

  const action = (label: string, onPress: () => void, disabled = busy) => (
    <Button
      label={label}
      variant="outlined"
      disabled={disabled}
      style={{ width: '100%', paddingVertical: 12, borderRadius: 12, borderColor: palette.border }}
      onPress={onPress}
    />
  );

  const backButton = action('Back to Admin Dashboard', () => {
    setErrorMessage('');
    setPage('home');
  }, false);

  const loadCustomers = async (target: 'customers' | 'billing') => {
    setPage(target);
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/v1/customers?status=all&per_page=100');
      setCustomersResponse(response);
    } catch (error) {
      reportError(error, 'Unable to load customer records.');
    } finally {
      setBusy(false);
    }
  };

  const loadCustomerDetail = async (customerId: string) => {
    setPage('customerDetail');
    setBusy(true);
    setErrorMessage('');
    setCustomerTraffic(null);
    setCustomerTrafficPolling(false);
    try {
      const response = await request('/v1/customers/' + encodeURIComponent(customerId));
      setSelectedCustomer(response.data ?? null);
    } catch (error) {
      reportError(error, 'Unable to load the customer record.');
    } finally {
      setBusy(false);
    }
  };

  const loadCustomerTraffic = async (customerId: string) => {
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/v1/network/traffic?customer_id=' + encodeURIComponent(customerId));
      setCustomerTraffic(response);
      setCustomerTrafficPolling(true);
    } catch (error) {
      reportError(error, 'Unable to load customer live traffic.');
    } finally {
      setBusy(false);
    }
  };

  const loadPackageRequests = async () => {
    setPage('packageRequests');
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/v1/customer-package-change-requests');
      setPackageRequests(response.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to load customer package requests.');
    } finally {
      setBusy(false);
    }
  };

  const updatePackageRequest = async (requestId: number, status: 'reviewing' | 'rejected', note: string) => {
    setBusy(true);
    setErrorMessage('');
    try {
      await request('/v1/customer-package-change-requests/' + requestId, {
        method: 'PATCH',
        body: { status, review_note: note },
      });
      const response = await request('/v1/customer-package-change-requests');
      setPackageRequests(response.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to update the package request.');
    } finally {
      setBusy(false);
    }
  };

  const loadCollections = async (customerId = collectionCustomerId.get().trim()) => {
    setPage('collections');
    setBusy(true);
    setErrorMessage('');
    setCollectionNotice('');
    setCollectionPreview(null);
    if (!customerId) {
      setCollectionResponse(null);
      setBusy(false);
      return;
    }

    try {
      const [customerResponse, historyResponse] = await Promise.all([
        request('/v1/customers/' + encodeURIComponent(customerId)),
        request('/v1/collections?per_page=50&customer_id=' + encodeURIComponent(customerId)),
      ]);
      const customer = customerResponse.data ?? null;
      const billing = customer?.billing ?? null;
      setCollectionResponse({
        customer: customer ? {
          name: customer.name,
          customer_id: customer.customerId,
          mobile: customer.mobile,
          status: customer.status,
          pppoe_username: customer.pppoe?.username,
        } : null,
        billing: billing ? {
          billing_type: billing.billingType,
          monthly_rent: billing.monthlyRent,
          paid_amount: billing.paidAmount,
          due_amount: billing.dueAmount,
          expiry_date: billing.expiryDate,
        } : null,
        recent_collections: (historyResponse.data ?? []).map((collection: ApiObject) => ({
          ...collection,
          invoice_no: collection.invoice_number,
          collection_date: collection.date,
        })),
      });
    } catch (error) {
      reportError(error, 'Unable to load this customer’s billing and collection history.');
    } finally {
      setBusy(false);
    }
  };

  const previewCollection = async () => {
    const customerId = collectionCustomerId.get().trim();
    const amount = Number(collectionAmount.get().trim());
    const collectionDateValue = collectionDate.get().trim();
    const expiryDate = collectionExpiry.get().trim();
    if (!customerId || !Number.isFinite(amount) || amount <= 0 || !collectionDateValue) {
      setErrorMessage('Enter a customer ID, valid amount and collection date before previewing.');
      return;
    }

    setBusy(true);
    setErrorMessage('');
    setCollectionNotice('');
    setCollectionPreview(null);
    try {
      const response = await request('/v1/collections/preview', {
        method: 'POST',
        body: {
          customer_id: customerId,
          amount,
          collection_date: collectionDateValue,
          expiry_date: expiryDate || undefined,
        },
      });
      setCollectionPreview(response.data ?? null);
    } catch (error) {
      reportError(error, 'Unable to preview this payment collection.');
    } finally {
      setBusy(false);
    }
  };

  const submitCollection = async () => {
    if (!collectionPreview) {
      setErrorMessage('Preview the collection before confirming it.');
      return;
    }
    const customerId = collectionCustomerId.get().trim();
    const amount = Number(collectionAmount.get().trim());
    const paymentMethod = collectionMethod.get().trim().toLowerCase();
    const collectionDateValue = collectionDate.get().trim();
    const expiryDate = collectionExpiry.get().trim();
    if (!customerId || !Number.isFinite(amount) || amount <= 0) {
      setErrorMessage('Enter a customer ID and a valid collection amount.');
      return;
    }
    if (!['cash', 'bkash', 'nagad', 'rocket', 'bank', 'other'].includes(paymentMethod)) {
      setErrorMessage('Choose cash, bKash, Nagad, Rocket, bank or other as the payment method.');
      return;
    }
    if (!collectionDateValue) {
      setErrorMessage('Enter the collection date and time.');
      return;
    }

    setBusy(true);
    setErrorMessage('');
    setCollectionNotice('');
    try {
      const response = await request('/v1/collections', {
        method: 'POST',
        body: {
          customer_id: customerId,
          amount,
          payment_method: paymentMethod,
          collection_date: collectionDateValue,
          expiry_date: expiryDate || undefined,
          transaction_id: collectionReference.get().trim() || undefined,
          notes: collectionNotes.get().trim() || undefined,
          payment_attempt_key: collectionAttemptKey,
        },
      });
      const collectionMessages = [
        String(response.message ?? 'Payment collection recorded.'),
        ...(Array.isArray(response.warnings) ? response.warnings : []),
        typeof response.sms_message === 'string' ? response.sms_message : null,
      ].filter(Boolean);
      setCollectionNotice(collectionMessages.join(' '));
      setCollectionAttemptKey(Crypto.randomUUID());
      setCollectionPreview(null);
      collectionAmount.set('');
      collectionReference.set('');
      collectionNotes.set('');

      try {
        const history = await request('/v1/collections?per_page=50&customer_id=' + encodeURIComponent(customerId));
        setCollectionResponse((current) => current ? {
          ...current,
          billing: current.billing ? { ...current.billing, ...response.billing } : response.billing,
          recent_collections: (history.data ?? []).map((collection: ApiObject) => ({
            ...collection,
            invoice_no: collection.invoice_number,
            collection_date: collection.date,
          })),
        } : current);
      } catch (historyError) {
        reportError(historyError, 'Payment recorded, but collection history could not be refreshed.');
      }
    } catch (error) {
      reportError(error, 'Unable to record the payment collection.');
    } finally {
      setBusy(false);
    }
  };

  const loadNetwork = async () => {
    setPage('mikrotik');
    setBusy(true);
    setErrorMessage('');
    try {
      const [trafficResponse, routerResponse] = await Promise.all([
        request('/v1/network/traffic'),
        request('/v1/network/routers'),
      ]);
      setNetworkTraffic(trafficResponse);
      setRouters(routerResponse.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to load MikroTik network status.');
    } finally {
      setBusy(false);
    }
  };

  const loadOlts = async () => {
    setPage('olts');
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/v1/network/olts');
      setOlts(response.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to load OLT inventory.');
    } finally {
      setBusy(false);
    }
  };

  const loadOnus = async () => {
    setPage('onus');
    setBusy(true);
    setErrorMessage('');
    try {
      const query = [
        'per_page=100',
        'q=' + encodeURIComponent(onuSearch.get().trim()),
        'status=' + encodeURIComponent(onuStatus.get().trim()),
        'optical=' + encodeURIComponent(onuOptical.get().trim()),
        'pon_port=' + encodeURIComponent(onuPon.get().trim()),
      ].join('&');
      const response = await request('/v1/network/onus?' + query);
      setOnus(response.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to load ONU monitoring data.');
    } finally {
      setBusy(false);
    }
  };

  const loadNetworkEvents = async (status: 'active' | 'resolved' | 'all' = networkEventFilter) => {
    setPage('networkEvents');
    setNetworkEventFilter(status);
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/v1/network/events?status=' + encodeURIComponent(status) + '&per_page=100');
      setNetworkEvents(response.data ?? []);
      setNetworkEventStats(response.stats ?? {});
    } catch (error) {
      reportError(error, 'Unable to load NOC alarm incidents.');
    } finally {
      setBusy(false);
    }
  };

  const openNetworkEvent = async (eventId: number) => {
    setPage('networkEventDetail');
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/v1/network/events/' + eventId);
      setSelectedNetworkEvent(response.data ?? null);
    } catch (error) {
      reportError(error, 'Unable to load this network incident.');
    } finally {
      setBusy(false);
    }
  };

  const updateNetworkEventStatus = async (eventId: number, status: 'acknowledged' | 'resolved' | 'open') => {
    setBusy(true);
    setErrorMessage('');
    try {
      await request('/v1/network/events/' + eventId, { method: 'PATCH', body: { status } });
      await loadNetworkEvents(networkEventFilter);
    } catch (error) {
      reportError(error, 'Unable to update the network incident.');
    } finally {
      setBusy(false);
    }
  };

  const runOltDiagnostics = async (deviceId: number) => {
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/v1/network/olts/' + deviceId + '/diagnostics', { method: 'POST', body: {} });
      setDiagnostics((current) => ({ ...current, [String(deviceId)]: response.diagnostic ?? response }));
    } catch (error) {
      reportError(error, 'Unable to run the read-only OLT diagnostic.');
    } finally {
      setBusy(false);
    }
  };

  const loadSupport = async () => {
    setPage('support');
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/mobile/v1/support/calls/overview');
      setSupportOverview(response.data ?? {});
    } catch (error) {
      reportError(error, 'Unable to load the Support Call Centre.');
    } finally {
      setBusy(false);
    }
  };

  const setPresence = async (status: 'online' | 'away') => {
    setBusy(true);
    setErrorMessage('');
    try {
      await request('/mobile/v1/support/agents/presence', { method: 'PATCH', body: { status } });
      await loadSupport();
    } catch (error) {
      reportError(error, 'Unable to update Support agent presence.');
      setBusy(false);
    }
  };

  const updateCallback = async (callbackId: number, status: 'scheduled' | 'completed', note: string) => {
    setBusy(true);
    setErrorMessage('');
    try {
      await request('/mobile/v1/support/callbacks/' + callbackId, {
        method: 'PATCH',
        body: { status, note },
      });
      await loadSupport();
    } catch (error) {
      reportError(error, 'Unable to update the callback request.');
      setBusy(false);
    }
  };

  const acceptIncomingCall = async (callId: number) => {
    setBusy(true);
    setErrorMessage('');
    try {
      await request('/mobile/v1/support/calls/' + callId, {
        method: 'PATCH',
        body: { action: 'accept' },
      });
      setActiveCallId(callId);
      setCallNotice('');
    } catch (error) {
      reportError(error, 'Unable to accept the incoming support call.');
    } finally {
      setBusy(false);
    }
  };

  const declineIncomingCall = async (callId: number) => {
    setBusy(true);
    setErrorMessage('');
    try {
      await request('/mobile/v1/support/calls/' + callId, {
        method: 'PATCH',
        body: { action: 'decline' },
      });
      setIncomingCalls((current) => current.filter((call) => Number(call.id) !== callId));
    } catch (error) {
      reportError(error, 'Unable to decline the incoming support call.');
    } finally {
      setBusy(false);
    }
  };

  const startSupportCall = async (ticket: ApiObject) => {
    setBusy(true);
    setErrorMessage('');
    setCallNotice('Calling customer…');
    try {
      const response = await request('/mobile/v1/support/calls', {
        method: 'POST',
        body: {
          ticket_id: Number(ticket.id),
          customer_unique_id: String(ticket.customer_id ?? ''),
        },
      });
      const callId = Number(response.data?.id ?? 0);
      if (!callId) throw new Error('The server did not return a support call ID.');
      setPendingCallId(callId);
    } catch (error) {
      reportError(error, 'Unable to start the support call.');
      setCallNotice('');
    } finally {
      setBusy(false);
    }
  };

  useEffect(() => {
    if (page !== 'support') return;
    let active = true;
    const refreshIncoming = async () => {
      try {
        const response = await apiRequest('/mobile/v1/support/calls/incoming', { token });
        if (active) setIncomingCalls(response.data ?? []);
      } catch {
        // The call centre overview remains usable when incoming-call polling is temporarily unavailable.
      }
    };
    void refreshIncoming();
    const interval = setInterval(() => void refreshIncoming(), 4000);
    return () => {
      active = false;
      clearInterval(interval);
    };
  }, [page, token, apiRequest]);

  useEffect(() => {
    if (pendingCallId === null) return;
    let active = true;
    let attempts = 0;
    let timer: ReturnType<typeof setTimeout>;
    const pollCall = async () => {
      if (!active) return;
      try {
        const response = await apiRequest('/mobile/v1/support/calls/' + pendingCallId, { token });
        const status = String(response.data?.status ?? '');
        if (status === 'accepted') {
          setActiveCallId(pendingCallId);
          setPendingCallId(null);
          setCallNotice('');
          return;
        }
        if (['rejected', 'ended', 'missed'].includes(status)) {
          setPendingCallId(null);
          setCallNotice('The call was not answered.');
          return;
        }
      } catch (error) {
        if (active) reportError(error, 'Unable to check the support call status.');
      }
      attempts += 1;
      if (active && attempts >= 48) {
        setPendingCallId(null);
        setCallNotice('No answer. Try again later.');
        return;
      }
      if (active) timer = setTimeout(() => void pollCall(), 2500);
    };
    void pollCall();
    return () => {
      active = false;
      clearTimeout(timer);
    };
  }, [pendingCallId, token, apiRequest]);

  const loadTickets = async () => {
    setPage('tickets');
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/mobile/v1/support/tickets');
      setTickets(response.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to load support tickets.');
    } finally {
      setBusy(false);
    }
  };

  const openTicket = async (ticket: ApiObject) => {
    setSelectedTicket(ticket);
    setPage('ticket');
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/mobile/v1/support/tickets/' + ticket.id + '/messages');
      setTicketMessages(response.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to load ticket messages.');
    } finally {
      setBusy(false);
    }
  };

  const sendTicketMessage = async () => {
    const message = ticketMessage.get().trim();
    if (!selectedTicket || !message) return;
    setBusy(true);
    setErrorMessage('');
    try {
      await request('/mobile/v1/support/tickets/' + selectedTicket.id + '/messages', {
        method: 'POST',
        body: { message },
      });
      ticketMessage.set('');
      const response = await request('/mobile/v1/support/tickets/' + selectedTicket.id + '/messages');
      setTicketMessages(response.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to send the support message.');
    } finally {
      setBusy(false);
    }
  };

  const loadCallHistory = async () => {
    setPage('callHistory');
    setBusy(true);
    setErrorMessage('');
    try {
      const response = await request('/mobile/v1/support/calls/history?per_page=50');
      setTickets(response.data ?? []);
    } catch (error) {
      reportError(error, 'Unable to load call history.');
    } finally {
      setBusy(false);
    }
  };

  useEffect(() => {
    if (page !== 'mikrotik') return;
    let active = true;
    const refreshNetwork = async () => {
      try {
        const [traffic, routerResponse] = await Promise.all([
          apiRequest('/v1/network/traffic', { token }),
          apiRequest('/v1/network/routers', { token }),
        ]);
        if (active) {
          setNetworkTraffic(traffic);
          setRouters(routerResponse.data ?? []);
        }
      } catch (error) {
        if (active) reportError(error, 'Unable to refresh MikroTik telemetry.');
      }
    };
    const interval = setInterval(() => void refreshNetwork(), 5000);
    return () => {
      active = false;
      clearInterval(interval);
    };
  }, [page, token, apiRequest]);

  useEffect(() => {
    const customerId = String(selectedCustomer?.customerId ?? '');
    if (page !== 'customerDetail' || !customerId || !customerTrafficPolling) return;
    let active = true;
    const refreshTraffic = async () => {
      try {
        const response = await apiRequest('/v1/network/traffic?customer_id=' + encodeURIComponent(customerId), { token });
        if (active) setCustomerTraffic(response);
      } catch (error) {
        if (active) reportError(error, 'Unable to refresh customer live traffic.');
      }
    };
    const interval = setInterval(() => void refreshTraffic(), 5000);
    return () => {
      active = false;
      clearInterval(interval);
    };
  }, [page, selectedCustomer?.customerId, customerTrafficPolling, token, apiRequest]);

  const customerRows: ApiObject[] = customersResponse?.data ?? [];
  const customerMeta: ApiObject = customersResponse?.meta ?? {};
  const filteredCustomers = customerRows.filter((customer) => {
    const query = customerSearch.get().trim().toLowerCase();
    if (!query) return true;
    return [
      customer.customerId,
      customer.name,
      customer.mobile,
      customer.pppoe?.username,
      customer.pppoe?.routerName,
    ].some((value) => String(value ?? '').toLowerCase().includes(query));
  });
  const billingRows = customerRows.filter((customer) => customer.billing);
  const dueTotal = billingRows.reduce((total, customer) => total + Number(customer.billing?.dueAmount ?? 0), 0);

  let content: ReactNode;

  if (page === 'home') {
    content = (
      <>
        {card(
          <>
            {caption('ADMIN / NOC WORKSPACE')}
            {heading('X-Link Billing')}
            <Text textStyle={{ color: palette.muted, fontSize: 13 }}>
              Customer operations, billing visibility, network monitoring and support tools.
            </Text>
            {metric('MikroTik routers', String(routers.length))}
            {metric('OLT devices', String(olts.length))}
            {metric('Mapped ONUs', String(onus.length))}
          </>,
        )}
        {!supportOnly && canReadCustomers ? action('Customer Management', () => void loadCustomers('customers')) : null}
        {!supportOnly && canReadCustomers ? action('Billing Overview', () => void loadCustomers('billing')) : null}
        {!supportOnly && (canReadPaymentHistory || canCollectPayments) ? action(canCollectPayments ? 'Payment Collection' : 'Payment History', () => void loadCollections()) : null}
        {!supportOnly && (canReadPackageRequests || canManagePackageRequests) ? action(canManagePackageRequests ? 'Customer Package Requests' : 'Package Request Queue', () => void loadPackageRequests()) : null}
        {!supportOnly && canReadNetwork ? action('MikroTik & Live Sessions', () => void loadNetwork()) : null}
        {!supportOnly && canReadNetwork ? action('OLT Inventory', () => void loadOlts()) : null}
        {!supportOnly && canReadNetwork ? action('ONU / PON Monitoring', () => void loadOnus()) : null}
        {!supportOnly && canReadNetwork ? action('NOC Alarm Incidents', () => void loadNetworkEvents()) : null}
        {action('Support Call Centre', () => void loadSupport())}
        {action('Support Inbox & Chat', () => void loadTickets())}
        {action('Refresh Admin Dashboard', onRefresh)}
        {action('Sign out', onSignOut, false)}
      </>
    );
  } else if (page === 'customers') {
    content = (
      <>
        {backButton}
        {heading('Customer Management')}
        {caption('READ-ONLY CUSTOMER DIRECTORY')}
        {metric('Customers in directory', String(customerMeta.total ?? customerRows.length))}
        <TextInput
          value={customerSearch}
          onChangeText={(value) => customerSearch.set(value)}
          placeholder="Search ID, name, mobile, PPPoE or router"
          placeholderTextColor={palette.muted}
          style={{ width: '100%', padding: 12, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }}
          textStyle={{ color: palette.text, fontSize: 14 }}
        />
        {busy ? <Text textStyle={{ color: palette.muted }}>Loading customers…</Text> : null}
        {filteredCustomers.map((customer) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontSize: 16, fontWeight: '800' }}>
              {String(customer.name ?? 'Customer')}
            </Text>
            {metric('Customer ID', String(customer.customerId ?? '—'))}
            {metric('Status', String(customer.status ?? '—'))}
            {metric('Mobile', String(customer.mobile ?? 'Not available'))}
            {metric('PPPoE', String(customer.pppoe?.username ?? 'Not available'))}
            {metric('Router', String(customer.pppoe?.routerName ?? '—'))}
            {metric('Package', String(customer.package?.name ?? '—'))}
            {metric('Monthly rent', customer.billing ? money(customer.billing.monthlyRent) : 'Not available')}
            {metric('Current due', customer.billing ? money(customer.billing.dueAmount) : 'Not available', true)}
            {action('View customer details', () => void loadCustomerDetail(String(customer.customerId)), false)}
          </>,
          String(customer.customerId),
        ))}
        {!busy && filteredCustomers.length === 0 ? <Text textStyle={{ color: palette.muted }}>No customers match this search, or the API returned an empty page.</Text> : null}
        <Text textStyle={{ color: palette.muted, fontSize: 12 }}>
          Showing up to 100 records per API page. Customer editing/status changes are not exposed by the current mobile API.
        </Text>
      </>
    );
  } else if (page === 'customerDetail') {
    content = (
      <>
        {backButton}
        {heading(String(selectedCustomer?.name ?? 'Customer details'))}
        {caption('CUSTOMER RECORD · STAFF ACCESS')}
        {metric('Customer ID', String(selectedCustomer?.customerId ?? '—'))}
        {metric('Mobile', String(selectedCustomer?.mobile ?? '—'))}
        {metric('Email', String(selectedCustomer?.email ?? '—'))}
        {metric('Address', String(selectedCustomer?.address ?? '—'))}
        {metric('Status', String(selectedCustomer?.status ?? '—'))}
        {metric('Connection date', String(selectedCustomer?.connectionDate ?? '—'))}
        {metric('PPPoE username', String(selectedCustomer?.pppoe?.username ?? '—'))}
        {metric('Router', String(selectedCustomer?.pppoe?.routerName ?? '—'))}
        {metric('PPPoE status', String(selectedCustomer?.pppoe?.status ?? '—'))}
        {metric('Package', String(selectedCustomer?.package?.name ?? '—'))}
        {metric('Monthly rent', selectedCustomer?.billing ? money(selectedCustomer.billing.monthlyRent) : '—')}
        {metric('Current due', selectedCustomer?.billing ? money(selectedCustomer.billing.dueAmount) : '—', true)}
        {metric('Expiry date', String(selectedCustomer?.billing?.expiryDate ?? '—'))}
        {canReadNetwork ? action('Load customer live traffic', () => void loadCustomerTraffic(String(selectedCustomer?.customerId ?? ''))) : null}
        {customerTraffic ? card(
          <>
            {caption('LIVE CUSTOMER PPPoE TRAFFIC')}
            {metric('Connection', customerTraffic.online ? 'Online' : 'Offline')}
            {metric('Download', String(customerTraffic.download_bits_per_second ?? 0) + ' bps')}
            {metric('Upload', String(customerTraffic.upload_bits_per_second ?? 0) + ' bps')}
            {metric('Last sample', String(customerTraffic.timestamp ?? '—'))}
          </>,
        ) : null}
        {canReadPackageRequests || canManagePackageRequests ? action(canManagePackageRequests ? 'Open package requests' : 'View package request queue', () => void loadPackageRequests()) : null}
      </>
    );
  } else if (page === 'billing') {
    content = (
      <>
        {backButton}
        {heading('Billing Overview')}
        {caption('CUSTOMER BILLING DETAILS AVAILABLE TO THIS STAFF ACCOUNT')}
        {metric('Customers loaded', String(customerRows.length))}
        {metric('Customers with billing data', String(billingRows.length))}
        {metric('Due total on this page', money(dueTotal), true)}
        {billingRows.map((customer) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontSize: 16, fontWeight: '800' }}>{String(customer.name ?? 'Customer')}</Text>
            {metric('Customer ID', String(customer.customerId ?? '—'))}
            {metric('Monthly rent', money(customer.billing?.monthlyRent))}
            {metric('Current due', money(customer.billing?.dueAmount), true)}
            {metric('Expiry date', String(customer.billing?.expiryDate ?? '—'))}
            {metric('Package', String(customer.package?.name ?? '—'))}
          </>,
          String(customer.customerId),
        ))}
        {!busy && billingRows.length === 0 ? (
          <Text textStyle={{ color: palette.red, fontSize: 14 }}>
            Billing details were not included in the customer API response. The staff role needs the applicable billing/report permissions.
          </Text>
        ) : null}
        <Text textStyle={{ color: palette.muted, fontSize: 12 }}>
          Totals cover only the loaded API page, not the entire customer database. Invoice generation and billing edits are not exposed by the current mobile API.
        </Text>
        {action('Refresh billing data', () => void loadCustomers('billing'))}
      </>
    );
  } else if (page === 'collections') {
    const collectionRows: ApiObject[] = collectionResponse?.recent_collections ?? [];
    content = (
      <>
        {backButton}
        {heading(canCollectPayments ? 'Payment Collection' : 'Payment History')}
        {caption(canCollectPayments ? 'MANUAL STAFF COLLECTION · ACCOUNTING ENTRY' : 'READ-ONLY PAYMENT HISTORY')}
        {card(
          <>
            <Text textStyle={{ color: palette.muted, fontSize: 12 }}>
              {canCollectPayments
                ? 'Staff-verified cash, bank and MFS collections are posted to the customer ledger. Gateway payments must still be verified by their provider workflow.'
                : 'Read-only payment history. This account cannot preview or post a collection.'}
            </Text>
            <TextInput value={collectionCustomerId} onChangeText={(value) => { collectionCustomerId.set(value); setCollectionCustomerIdValue(value); setCollectionPreview(null); }} placeholder="Customer ID" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
            {action('Load customer billing and history', () => void loadCollections(collectionCustomerId.get().trim()), !collectionCustomerIdValue.trim())}
            {collectionResponse?.customer ? card(
              <>
                <Text textStyle={{ color: palette.heading, fontSize: 15, fontWeight: '800' }}>
                  {String(collectionResponse.customer.name ?? 'Customer')}
                </Text>
                {metric('Customer ID', String(collectionResponse.customer.customer_id ?? '—'))}
                {metric('Mobile', String(collectionResponse.customer.mobile ?? '—'))}
                {metric('Status', String(collectionResponse.customer.status ?? '—'))}
                {metric('PPPoE', String(collectionResponse.customer.pppoe_username ?? '—'))}
              </>,
            ) : null}
            {collectionResponse?.billing ? card(
              <>
                {caption('CURRENT BILLING BALANCE')}
                {metric('Billing type', String(collectionResponse.billing.billing_type ?? '—'))}
                {metric('Monthly rent', money(collectionResponse.billing.monthly_rent))}
                {metric('Already paid', money(collectionResponse.billing.paid_amount))}
                {metric('Current due', money(collectionResponse.billing.due_amount), true)}
                {metric('Current expiry', String(collectionResponse.billing.expiry_date ?? '—'))}
              </>,
            ) : null}
            {canCollectPayments ? (
              <>
            <TextInput value={collectionAmount} onChangeText={(value) => { collectionAmount.set(value); setCollectionPreview(null); }} placeholder="Collection amount (BDT)" keyboardType="decimal-pad" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
            <TextInput value={collectionMethod} onChangeText={(value) => collectionMethod.set(value)} placeholder="cash / bkash / nagad / rocket / bank / other" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
            <TextInput value={collectionDate} onChangeText={(value) => { collectionDate.set(value); setCollectionPreview(null); }} placeholder="Collection date and time (YYYY-MM-DD HH:mm:ss)" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
            <TextInput value={collectionExpiry} onChangeText={(value) => { collectionExpiry.set(value); setCollectionPreview(null); }} placeholder="Manual expiry override (optional, YYYY-MM-DD)" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
            <Text textStyle={{ color: palette.muted, fontSize: 11 }}>
              Leave manual expiry blank to use the server’s prepaid or postpaid billing calculation.
            </Text>
            <TextInput value={collectionReference} onChangeText={(value) => collectionReference.set(value)} placeholder="Transaction / receipt reference (optional)" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
            <TextInput value={collectionNotes} onChangeText={(value) => collectionNotes.set(value)} placeholder="Collection notes (optional)" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
            {action('Preview collection', () => void previewCollection(), !collectionCustomerIdValue.trim())}
            {collectionPreview ? card(
              <>
                {caption('SERVER-CALCULATED COLLECTION PREVIEW')}
                {metric('Current due', money(collectionPreview.current_due))}
                {metric('Due after collection', money(collectionPreview.due_amount))}
                {metric('Advance credit', money(collectionPreview.advance_paid))}
                {metric('Calculated expiry', String(collectionPreview.expiry_date ?? '—'))}
                {caption('No accounting entry is created until you confirm this preview.')}
                {action('Confirm and record collection', () => void submitCollection())}
              </>,
            ) : null}
            {collectionNotice ? <Text textStyle={{ color: palette.green, fontSize: 13 }}>{collectionNotice}</Text> : null}
              </>
            ) : null}
          </>,
        )}
        {caption('RECENT COLLECTION HISTORY')}
        {metric('Records', String(collectionRows.length))}
        {collectionRows.map((collection, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontSize: 15, fontWeight: '800' }}>
              {String(collection.invoice_no ?? 'Collection receipt')}
            </Text>
            {metric('Amount', money(collection.amount))}
            {metric('Method / status', String(collection.payment_method ?? '—') + ' · ' + String(collection.payment_status ?? '—'))}
            {metric('Reference', String(collection.transaction_id ?? '—'))}
            {metric('Collected by', String(collection.collected_by ?? '—'))}
            {metric('Date', String(collection.collection_date ?? '—'))}
            {collection.details ? <Text textStyle={{ color: palette.muted, fontSize: 12 }}>{String(collection.details)}</Text> : null}
          </>,
          String(collection.id ?? index),
        ))}
        {!busy && collectionResponse && collectionRows.length === 0 ? <Text textStyle={{ color: palette.muted }}>No payment collection records exist for this customer yet.</Text> : null}
      </>
    );
  } else if (page === 'packageRequests') {
    content = (
      <>
        {backButton}
        {heading(canManagePackageRequests ? 'Customer Package Requests' : 'Package Request Queue')}
        {caption(canManagePackageRequests ? 'STAFF REVIEW WORKFLOW' : 'READ-ONLY REQUEST QUEUE')}
        {packageRequests.map((item, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontSize: 15, fontWeight: '800' }}>
              {String(item.customer_name ?? 'Customer')}
            </Text>
            {metric('Customer ID', String(item.customer_id ?? '—'))}
            {metric('Current package', String(item.current_package ?? '—'))}
            {metric('Requested package', String(item.requested_package ?? '—'))}
            {metric('Monthly price', money(item.monthly_price))}
            {metric('Status', String(item.status ?? '—'))}
            {metric('Requested at', String(item.created_at ?? '—'))}
            {item.customer_note ? <Text textStyle={{ color: palette.muted, fontSize: 12 }}>{String(item.customer_note)}</Text> : null}
            {item.review_note ? <Text textStyle={{ color: palette.muted, fontSize: 12 }}>{String(item.review_note)}</Text> : null}
            {canManagePackageRequests ? (
              <>
                {action('Mark reviewing', () => void updatePackageRequest(Number(item.id), 'reviewing', 'Request is under staff review.'))}
                {action('Reject request', () => void updatePackageRequest(Number(item.id), 'rejected', 'Request rejected by X-Link staff.'))}
              </>
            ) : null}
          </>,
          String(item.id ?? index),
        ))}
        {!busy && packageRequests.length === 0 ? <Text textStyle={{ color: palette.muted }}>No customer package requests are pending review.</Text> : null}
        {action('Refresh package requests', () => void loadPackageRequests())}
      </>
    );
  } else if (page === 'mikrotik') {
    const sessionRouters: ApiObject[] = networkTraffic?.routers ?? [];
    content = (
      <>
        {backButton}
        {heading('MikroTik Monitoring')}
        {caption('LIVE PPPoE NETWORK TELEMETRY')}
        {card(
          <>
            {metric('Network status', String(networkTraffic?.status ?? 'Not checked'))}
            {metric('Active PPPoE sessions', networkTraffic?.active_sessions == null ? 'Unavailable' : String(networkTraffic.active_sessions))}
            {metric('Routers responding', String(networkTraffic?.successful_routers ?? 0))}
            {metric('Configured routers', String(networkTraffic?.router_count ?? routers.length))}
            {metric('Last checked', String(networkTraffic?.checked_at ?? '—'))}
          </>,
        )}
        {sessionRouters.map((router, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontWeight: '800' }}>{String(router.router_name ?? 'Router')}</Text>
            {metric('Status', String(router.status ?? 'unknown'))}
            {metric('Active sessions', router.active_sessions == null ? 'Unavailable' : String(router.active_sessions))}
            {metric('Synced at', String(router.synced_at ?? '—'))}
          </>,
          String(router.router_name ?? index),
        ))}
        {caption('ROUTER INVENTORY')}
        {routers.map((router, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontWeight: '800' }}>{String(router.router_name ?? 'MikroTik router')}</Text>
            {metric('Connection status', String(router.action ?? 'unknown'))}
            {metric('Latency', router.last_latency_ms == null ? '—' : String(router.last_latency_ms) + ' ms')}
            {metric('Location', String(router.location ?? '—'))}
            {metric('Last checked', String(router.last_checked_at ?? '—'))}
          </>,
          String(router.id ?? index),
        ))}
        {action('Refresh MikroTik status', () => void loadNetwork())}
      </>
    );
  } else if (page === 'olts') {
    content = (
      <>
        {backButton}
        {heading('OLT Inventory')}
        {caption('READ-ONLY INVENTORY AND ON-DEMAND DIAGNOSTICS')}
        {olts.map((olt, index) => {
          const diagnostic = diagnostics[String(olt.id)];
          return card(
            <>
              <Text textStyle={{ color: palette.heading, fontSize: 16, fontWeight: '800' }}>{String(olt.name ?? 'OLT')}</Text>
              {metric('Vendor / model', [olt.vendor, olt.model].filter(Boolean).join(' ') || '—')}
              {metric('Management IP', String(olt.ip_address ?? '—'))}
              {metric('Health', String(olt.health_status ?? olt.status ?? 'unknown'))}
              {metric('Online / total ONUs', String(olt.onu_online ?? 0) + ' / ' + String(olt.onu_total ?? 0))}
              {metric('Last checked', String(olt.last_checked_at ?? '—'))}
              {diagnostic ? (
                <Text textStyle={{ color: diagnostic.ok ? palette.green : palette.red, fontSize: 13 }}>
                  {String(diagnostic.message ?? diagnostic.status ?? 'Diagnostic complete')}
                </Text>
              ) : null}
              {action('Run read-only SNMP diagnostic', () => void runOltDiagnostics(Number(olt.id)))}
            </>,
            String(olt.id ?? index),
          );
        })}
        {!busy && olts.length === 0 ? <Text textStyle={{ color: palette.muted }}>No OLT inventory records returned by staging.</Text> : null}
        {action('Refresh OLT inventory', () => void loadOlts())}
      </>
    );
  } else if (page === 'onus') {
    content = (
      <>
        {backButton}
        {heading('ONU / PON Monitoring')}
        {caption('FRESH OPM DATA IS MARKED ONLY WHEN THE SERVER REPORTS IT AS FRESH')}
        <TextInput value={onuSearch} onChangeText={(value) => onuSearch.set(value)} placeholder="Search serial, MAC, ID, customer or OLT" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
        <TextInput value={onuStatus} onChangeText={(value) => onuStatus.set(value)} placeholder="Status: online / offline / los / dying_gasp" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
        <TextInput value={onuOptical} onChangeText={(value) => onuOptical.set(value)} placeholder="Optical: normal / warning / critical / stale" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
        <TextInput value={onuPon} onChangeText={(value) => onuPon.set(value)} placeholder="PON port (optional)" placeholderTextColor={palette.muted} style={{ width: '100%', padding: 11, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
        {action('Apply ONU filters', () => void loadOnus())}
        {onus.map((onu, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontSize: 15, fontWeight: '800' }}>{String(onu.olt ?? 'OLT') + ' · PON ' + String(onu.pon_port ?? '—')}</Text>
            {metric('ONU / Serial', String(onu.onu_id ?? '—') + ' · ' + String(onu.serial ?? '—'))}
            {metric('MAC', String(onu.mac ?? '—'))}
            {metric('Status', String(onu.status ?? 'unknown'))}
            {metric('Customer', String(onu.customer_id ?? 'Unmapped') + (onu.customer_name ? ' · ' + String(onu.customer_name) : ''))}
            {metric('RX power', onu.opm_fresh ? String(onu.rx_power_dbm ?? '—') + ' dBm' : 'Stale / unavailable', !onu.opm_fresh)}
            {metric('TX power', onu.opm_fresh ? String(onu.tx_power_dbm ?? '—') + ' dBm' : 'Stale / unavailable')}
            {metric('Last OPM', String(onu.opm_last_seen_at ?? '—'))}
          </>,
          String(onu.serial ?? onu.onu_id ?? index),
        ))}
        {!busy && onus.length === 0 ? <Text textStyle={{ color: palette.muted }}>No ONU records match the filters. Staging currently has no populated inventory.</Text> : null}
        {action('Load all ONUs', () => {
          onuSearch.set('');
          onuStatus.set('');
          onuOptical.set('');
          onuPon.set('');
          setBusy(true);
          setErrorMessage('');
          void request('/v1/network/onus?per_page=100')
            .then((response) => setOnus(response.data ?? []))
            .catch((error) => reportError(error, 'Unable to load ONUs.'))
            .finally(() => setBusy(false));
        }, false)}
      </>
    );
  } else if (page === 'networkEvents') {
    content = (
      <>
        {backButton}
        {heading('NOC Alarm Incidents')}
        {caption('SHARED WEB + ANDROID INCIDENT HISTORY')}
        {card(
          <>
            {metric('Active incidents', String(networkEventStats.active_total ?? 0))}
            {metric('POWER CUT', String(networkEventStats.power_cut ?? 0), Number(networkEventStats.power_cut ?? 0) > 0)}
            {metric('OPTICAL LOS', String(networkEventStats.optical_los ?? 0), Number(networkEventStats.optical_los ?? 0) > 0)}
            {metric('FIBER CUT SUSPECTED', String(networkEventStats.fiber_cut_suspected ?? 0), Number(networkEventStats.fiber_cut_suspected ?? 0) > 0)}
            {metric('Critical / warning', String(networkEventStats.critical ?? 0) + ' / ' + String(networkEventStats.warning ?? 0))}
            {metric('Resolved today', String(networkEventStats.resolved_today ?? 0))}
          </>,
        )}
        {action('Active incidents', () => void loadNetworkEvents('active'), false)}
        {action('Resolved history', () => void loadNetworkEvents('resolved'), false)}
        {action('All incidents', () => void loadNetworkEvents('all'), false)}
        {networkEvents.map((event, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontSize: 15, fontWeight: '800' }}>
              {String(event.title ?? 'Network incident')}
            </Text>
            {metric('Device', String(event.device?.name ?? event.device?.ip_address ?? 'Unknown OLT'))}
            {metric('Type', String(event.event_type ?? '—'))}
            {metric('Severity', String(event.severity ?? '—'), event.severity === 'critical')}
            {metric('Status', String(event.status ?? '—'))}
            {metric('Occurrences', String(event.occurrences ?? 1))}
            {metric('Last seen', String(event.last_seen_at ?? '—'))}
            {action('View incident details', () => void openNetworkEvent(Number(event.id)), false)}
          </>,
          String(event.id ?? index),
        ))}
        {!busy && networkEvents.length === 0 ? (
          <Text textStyle={{ color: palette.muted }}>No network incidents match this view.</Text>
        ) : null}
        {action('Refresh incidents', () => void loadNetworkEvents(networkEventFilter), false)}
      </>
    );
  } else if (page === 'networkEventDetail') {
    const event: ApiObject = selectedNetworkEvent ?? {};
    const metadata: ApiObject = event.metadata ?? {};
    const affectedOnus = Array.isArray(metadata.affected_onus) ? metadata.affected_onus.join(', ') : '';
    const status = String(event.status ?? '');
    content = (
      <>
        {action('Back to NOC Alarm Incidents', () => void loadNetworkEvents(networkEventFilter), false)}
        {heading(String(event.title ?? 'Network incident'))}
        {caption(String(event.event_type ?? 'NETWORK EVENT').toUpperCase())}
        {metric('Severity', String(event.severity ?? '—'), event.severity === 'critical')}
        {metric('Status', status || '—')}
        {metric('Device', String(event.device?.name ?? 'Unknown OLT'))}
        {metric('Vendor / model', [event.device?.vendor, event.device?.model].filter(Boolean).join(' ') || '—')}
        {metric('Management IP', String(event.device?.ip_address ?? '—'))}
        {metric('PON port', String(metadata.pon_port ?? '—'))}
        {metric('ONU ID', String(metadata.onu_id ?? '—'))}
        {metric('ONU serial', String(metadata.onu_serial ?? '—'))}
        {metric('Affected ONUs', affectedOnus || '—')}
        {metric('Occurrences', String(event.occurrences ?? 1))}
        {metric('First seen', String(event.first_seen_at ?? '—'))}
        {metric('Last seen', String(event.last_seen_at ?? '—'))}
        {metric('Acknowledged by', String(event.acknowledged_by ?? '—'))}
        {metric('Acknowledged at', String(event.acknowledged_at ?? '—'))}
        {metric('Resolved by', String(event.resolved_by ?? '—'))}
        {metric('Resolved at', String(event.resolved_at ?? '—'))}
        {metadata.evidence ? <Text textStyle={{ color: palette.muted, fontSize: 13 }}>{String(metadata.evidence)}</Text> : null}
        {metadata.confirmation === 'suspected_not_confirmed' ? (
          <Text textStyle={{ color: palette.red, fontSize: 13, fontWeight: '700' }}>
            Suspected incident only — not confirmed by field inspection.
          </Text>
        ) : null}
        {status === 'open' ? action('Acknowledge incident', () => void updateNetworkEventStatus(Number(event.id), 'acknowledged')) : null}
        {status === 'open' || status === 'acknowledged'
          ? action('Resolve incident', () => void updateNetworkEventStatus(Number(event.id), 'resolved'))
          : null}
        {status === 'resolved' ? action('Reopen incident', () => void updateNetworkEventStatus(Number(event.id), 'open')) : null}
      </>
    );
  } else if (page === 'support') {
    const stats: ApiObject = supportOverview?.stats ?? {};
    const waiting: ApiObject[] = supportOverview?.waiting ?? [];
    const agents: ApiObject[] = supportOverview?.agents ?? [];
    const callbacks: ApiObject[] = supportOverview?.callbacks ?? [];
    content = (
      <>
        {backButton}
        {heading('Support Call Centre')}
        {caption('NOC · SUPPORT · CUSTOMER CALLBACKS')}
        {card(
          <>
            {metric('Calls today', String(stats.calls_today ?? 0))}
            {metric('Answered today', String(stats.answered_today ?? 0))}
            {metric('Waiting now', String(stats.waiting_now ?? waiting.length))}
            {metric('Missed today', String(stats.missed_today ?? 0))}
            {metric('Open callbacks', String(stats.callbacks_open ?? callbacks.length))}
            {metric('Agents on call', String(stats.on_call_now ?? 0))}
          </>,
        )}
        {action('Set agent Online', () => void setPresence('online'))}
        {action('Set agent Away', () => void setPresence('away'))}
        {caption('INCOMING CALLS')}
        {incomingCalls.map((call) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontWeight: '800' }}>{'Incoming call #' + String(call.id)}</Text>
            {metric('Caller', String(call.initiator_type ?? '—'))}
            {metric('Ticket', String(call.ticket_no ?? 'Direct call'))}
            {action('Answer call', () => void acceptIncomingCall(Number(call.id)))}
            {action('Decline call', () => void declineIncomingCall(Number(call.id)))}
          </>,
          String(call.id),
        ))}
        {incomingCalls.length === 0 ? <Text textStyle={{ color: palette.muted }}>No incoming calls right now.</Text> : null}
        {callNotice ? <Text textStyle={{ color: palette.blue, fontSize: 13 }}>{callNotice}</Text> : null}
        {caption('WAITING CALL QUEUE')}
        {waiting.map((call, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontWeight: '800' }}>{String(call.customer_name ?? 'Customer')}</Text>
            {metric('Customer', String(call.customer_id ?? '—'))}
            {metric('Ticket', String(call.ticket_no ?? 'Direct call'))}
            {metric('Call ID', String(call.id ?? '—'))}
            {metric('Started', String(call.started_at ?? '—'))}
            {action('Answer call', () => void acceptIncomingCall(Number(call.id)))}
          </>,
          String(call.id ?? index),
        ))}
        {waiting.length === 0 ? <Text textStyle={{ color: palette.muted }}>No calls waiting.</Text> : null}
        {caption('AGENT TEAM')}
        {agents.map((agent, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontWeight: '700' }}>{String(agent.name ?? 'Support agent')}</Text>
            {metric('Presence', String(agent.status ?? 'unknown'))}
            {metric('Roles', Array.isArray(agent.roles) ? agent.roles.join(', ') : String(agent.roles ?? '—'))}
          </>,
          String(agent.id ?? index),
        ))}
        {caption('CALLBACK QUEUE')}
        {callbacks.map((callback, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontWeight: '800' }}>{String(callback.customer_name ?? 'Customer')}</Text>
            {metric('Customer ID', String(callback.customer_id ?? '—'))}
            {metric('Mobile', String(callback.mobile ?? '—'))}
            {metric('Status', String(callback.status ?? '—'))}
            {metric('Requested', String(callback.requested_at ?? '—'))}
            {action('Mark scheduled', () => void updateCallback(Number(callback.id), 'scheduled', String(callback.note ?? 'Callback scheduled from X-Link Billing.')))}
            {action('Mark completed', () => void updateCallback(Number(callback.id), 'completed', String(callback.note ?? 'Callback completed from X-Link Billing.')))}
          </>,
          String(callback.id ?? index),
        ))}
        {callbacks.length === 0 ? <Text textStyle={{ color: palette.muted }}>No callbacks in the current queue.</Text> : null}
        {action('Open call history', () => void loadCallHistory())}
        {action('Refresh Call Centre', () => void loadSupport())}
      </>
    );
  } else if (page === 'tickets') {
    content = (
      <>
        {backButton}
        {heading('Support Inbox')}
        {caption('CUSTOMER SUPPORT TICKETS')}
        {tickets.map((ticket, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontSize: 15, fontWeight: '800' }}>{String(ticket.subject ?? 'Support ticket')}</Text>
            {metric('Ticket', String(ticket.ticket_no ?? ticket.id ?? '—'))}
            {metric('Customer', String(ticket.customer_name ?? ticket.customer_id ?? '—'))}
            {metric('Status', String(ticket.status ?? '—'))}
            {action('Open conversation', () => void openTicket(ticket), false)}
            {action('Call this customer', () => void startSupportCall(ticket))}
          </>,
          String(ticket.id ?? index),
        ))}
        {!busy && tickets.length === 0 ? <Text textStyle={{ color: palette.muted }}>No support tickets were returned.</Text> : null}
        {action('Refresh tickets', () => void loadTickets())}
      </>
    );
  } else if (page === 'ticket') {
    content = (
      <>
        {action('Back to Support Inbox', () => void loadTickets(), false)}
        {heading(String(selectedTicket?.subject ?? 'Support conversation'))}
        {caption('TICKET ' + String(selectedTicket?.ticket_no ?? selectedTicket?.id ?? '—'))}
        {ticketMessages.map((message, index) => card(
          <>
            <Text textStyle={{ color: palette.blue, fontSize: 12, fontWeight: '800' }}>{String(message.sender_type ?? 'message')}</Text>
            <Text textStyle={{ color: palette.text, fontSize: 14 }}>{String(message.message ?? '')}</Text>
            <Text textStyle={{ color: palette.muted, fontSize: 11 }}>{String(message.created_at ?? '')}</Text>
          </>,
          String(message.id ?? index),
        ))}
        <TextInput
          value={ticketMessage}
          onChangeText={(value) => ticketMessage.set(value)}
          placeholder="Write a support reply"
          placeholderTextColor={palette.muted}
          style={{ width: '100%', padding: 12, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }}
          textStyle={{ color: palette.text, fontSize: 14 }}
        />
        {action('Send message', () => void sendTicketMessage())}
        {action('Refresh conversation', () => selectedTicket ? void openTicket(selectedTicket) : undefined)}
      </>
    );
  } else {
    content = (
      <>
        {backButton}
        {heading('Support Call History')}
        {tickets.map((call, index) => card(
          <>
            <Text textStyle={{ color: palette.heading, fontWeight: '800' }}>{'#' + String(call.id ?? '—') + ' · ' + String(call.customer_name ?? 'Customer')}</Text>
            {metric('Status', String(call.status ?? '—'))}
            {metric('Started', String(call.started_at ?? '—'))}
            {metric('Ticket', String(call.ticket_no ?? '—'))}
            {metric('Duration', String(call.duration_seconds ?? '—') + ' sec')}
          </>,
          String(call.id ?? index),
        ))}
        {!busy && tickets.length === 0 ? <Text textStyle={{ color: palette.muted }}>No call history was returned.</Text> : null}
        {action('Refresh call history', () => void loadCallHistory())}
      </>
    );
  }

  if (activeCallId !== null) {
    return <SupportVoiceCall callId={activeCallId} token={token} apiRequest={apiRequest} palette={palette} onEnd={() => setActiveCallId(null)} />;
  }

  return (
    <Column spacing={14} style={{ width: '100%' }}>
      {errorMessage ? <Text textStyle={{ color: palette.red, fontSize: 13 }}>{errorMessage}</Text> : null}
      {busy ? <Text textStyle={{ color: palette.muted, fontSize: 12 }}>Loading…</Text> : null}
      {content}
    </Column>
  );
}

function money(value: unknown): string {
  const amount = Number(value ?? 0);
  return '৳' + (Number.isFinite(amount) ? amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '0.00');
}
