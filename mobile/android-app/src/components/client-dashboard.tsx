import { useEffect, useState } from 'react';
import { Button, Column, Row, Text, TextInput, useNativeState } from '@expo/ui';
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
type ApiRequest = (path: string, options?: { method?: string; body?: ApiObject; token?: string }) => Promise<ApiObject>;
type ClientTab = 'home' | 'usage' | 'payments' | 'support' | 'account';
type NativeStringState = { get: () => string; set: (value: string) => void };

type Props = {
  token: string;
  dashboard: ApiObject;
  palette: Palette;
  apiRequest: ApiRequest;
  onRefresh: () => void;
  onSignOut: () => void;
};

export function ClientDashboard({ token, dashboard, palette, apiRequest, onRefresh, onSignOut }: Props) {
  const [tab, setTab] = useState<ClientTab>('home');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [traffic, setTraffic] = useState<ApiObject | null>(null);
  const [payments, setPayments] = useState<ApiObject[]>([]);
  const [submissions, setSubmissions] = useState<ApiObject[]>([]);
  const [tickets, setTickets] = useState<ApiObject[]>([]);
  const [selectedTicket, setSelectedTicket] = useState<ApiObject | null>(null);
  const [messages, setMessages] = useState<ApiObject[]>([]);
  const [packages, setPackages] = useState<ApiObject[]>([]);
  const [packageRequests, setPackageRequests] = useState<ApiObject[]>([]);
  const [activeCallId, setActiveCallId] = useState<number | null>(null);
  const [callStatus, setCallStatus] = useState('');
  const amount = useNativeState('');
  const paymentMethod = useNativeState('bkash');
  const paymentReference = useNativeState('');
  const paymentNote = useNativeState('');
  const ticketSubject = useNativeState('');
  const ticketMessage = useNativeState('');
  const replyMessage = useNativeState('');
  const packageNote = useNativeState('');
  const selectedPackageId = useNativeState('');

  const request = (path: string, options: { method?: string; body?: ApiObject } = {}) =>
    apiRequest(path, { ...options, token });

  const loadPayments = async () => {
    const [history, pending] = await Promise.all([
      request('/portal/v1/payments?per_page=50'),
      request('/portal/v1/payment-submissions'),
    ]);
    setPayments(history.data ?? []);
    setSubmissions(pending.data ?? []);
  };

  const loadTickets = async () => {
    const response = await request('/mobile/v1/support/tickets');
    setTickets(response.data ?? []);
  };

  const loadPackageRequests = async () => {
    const [history, available] = await Promise.all([
      request('/portal/v1/package-change-requests'),
      request('/portal/v1/packages'),
    ]);
    setPackageRequests(history.data ?? []);
    setPackages(available.data ?? []);
  };

  const openTab = async (next: ClientTab) => {
    setTab(next);
    setError('');
    setNotice('');
    if (next === 'usage' && !traffic) {
      setBusy(true);
      try {
        setTraffic(await request('/portal/v1/traffic'));
      } catch (e) {
        setError(e instanceof Error ? e.message : 'Unable to load live usage.');
      } finally { setBusy(false); }
    }
    if (next === 'payments') {
      setBusy(true);
      try { await loadPayments(); }
      catch (e) { setError(e instanceof Error ? e.message : 'Unable to load payment history.'); }
      finally { setBusy(false); }
    }
    if (next === 'support') {
      setBusy(true);
      try { await loadTickets(); }
      catch (e) { setError(e instanceof Error ? e.message : 'Unable to load Support tickets.'); }
      finally { setBusy(false); }
    }
    if (next === 'account') {
      setBusy(true);
      try { await loadPackageRequests(); }
      catch (e) { setError(e instanceof Error ? e.message : 'Unable to load package options.'); }
      finally { setBusy(false); }
    }
  };

  const refreshTraffic = async () => {
    setBusy(true); setError('');
    try { setTraffic(await request('/portal/v1/traffic')); }
    catch (e) { setError(e instanceof Error ? e.message : 'Unable to refresh live usage.'); }
    finally { setBusy(false); }
  };

  const submitPaymentReference = async () => {
    const value = Number(amount.get().trim());
    const reference = paymentReference.get().trim();
    if (!Number.isFinite(value) || value <= 0 || !reference) {
      setError('Enter a valid amount and transaction reference.');
      return;
    }
    setBusy(true); setError(''); setNotice('');
    try {
      const result = await request('/portal/v1/payment-submissions', {
        method: 'POST',
        body: {
          amount: value,
          payment_method: paymentMethod.get().trim().toLowerCase(),
          transaction_reference: reference,
          paid_at: new Date().toISOString(),
          customer_note: paymentNote.get().trim() || undefined,
        },
      });
      setNotice(result.message || 'Payment reference submitted for staff verification.');
      amount.set(''); paymentReference.set(''); paymentNote.set('');
      await loadPayments();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to submit the payment reference.'); }
    finally { setBusy(false); }
  };

  const createTicket = async () => {
    const subject = ticketSubject.get().trim();
    const message = ticketMessage.get().trim();
    if (!subject || !message) { setError('Enter a subject and describe the issue.'); return; }
    setBusy(true); setError(''); setNotice('');
    try {
      const result = await request('/mobile/v1/support/tickets', {
        method: 'POST', body: { subject, message, category: 'internet' },
      });
      setSelectedTicket(result.data ?? null);
      ticketSubject.set(''); ticketMessage.set('');
      await loadTickets();
      setNotice('Support ticket created.');
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to create Support ticket.'); }
    finally { setBusy(false); }
  };

  const openTicket = async (ticket: ApiObject) => {
    setBusy(true); setError(''); setSelectedTicket(ticket);
    try {
      const result = await request('/mobile/v1/support/tickets/' + ticket.id + '/messages');
      setMessages(result.data ?? []);
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to load ticket conversation.'); }
    finally { setBusy(false); }
  };

  const sendReply = async () => {
    if (!selectedTicket || !replyMessage.get().trim()) return;
    setBusy(true); setError('');
    try {
      await request('/mobile/v1/support/tickets/' + selectedTicket.id + '/messages', {
        method: 'POST', body: { message: replyMessage.get().trim() },
      });
      replyMessage.set('');
      const result = await request('/mobile/v1/support/tickets/' + selectedTicket.id + '/messages');
      setMessages(result.data ?? []);
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to send the reply.'); }
    finally { setBusy(false); }
  };

  const requestCall = async () => {
    if (!selectedTicket) { setError('Open a Support ticket before starting a call.'); return; }
    setBusy(true); setError(''); setCallStatus('Calling Support…');
    try {
      const result = await request('/mobile/v1/support/calls', {
        method: 'POST', body: { ticket_id: selectedTicket.id },
      });
      setActiveCallId(Number(result.data?.id));
      setCallStatus('Waiting for a Support agent to accept…');
    } catch (e) { setCallStatus(''); setError(e instanceof Error ? e.message : 'Unable to start the Support call.'); }
    finally { setBusy(false); }
  };

  useEffect(() => {
    if (!activeCallId) return;
    let active = true;
    const checkCall = async () => {
      try {
        const result = await apiRequest('/mobile/v1/support/calls/' + activeCallId, { token });
        const status = result.data?.status;
        if (!active) return;
        if (status === 'accepted') setCallStatus('accepted');
        else if (status === 'ended' || status === 'missed' || status === 'rejected' || status === 'cancelled') {
          setCallStatus('The Support call has ended.'); setActiveCallId(null);
        }
      } catch { /* Keep waiting while the call status endpoint is temporarily unavailable. */ }
    };
    const timer = setInterval(() => void checkCall(), 2500);
    void checkCall();
    return () => { active = false; clearInterval(timer); };
  }, [activeCallId, apiRequest, token]);

  const submitPackageRequest = async () => {
    const id = Number(selectedPackageId.get());
    if (!Number.isInteger(id) || id <= 0) { setError('Choose a package first.'); return; }
    setBusy(true); setError(''); setNotice('');
    try {
      const result = await request('/portal/v1/package-change-requests', {
        method: 'POST', body: { package_id: id, customer_note: packageNote.get().trim() || undefined },
      });
      setNotice(result.message || 'Package-change request submitted for review.');
      packageNote.set(''); await loadPackageRequests();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to submit package request.'); }
    finally { setBusy(false); }
  };

  const card = (children: React.ReactNode) => (
    <Column spacing={8} style={{ width: '100%', padding: 16, backgroundColor: palette.card, borderRadius: 16, borderWidth: 1, borderColor: palette.border }}>
      {children}
    </Column>
  );
  const heading = (value: string) => <Text textStyle={{ color: palette.heading, fontSize: 18, fontWeight: '800' }}>{value}</Text>;
  const caption = (value: string) => <Text textStyle={{ color: palette.muted, fontSize: 12 }}>{value}</Text>;
  const metric = (label: string, value: unknown) => (
    <Row alignment="center" spacing={8} style={{ width: '100%', paddingVertical: 5 }}>
      <Text style={{ width: '48%' }} textStyle={{ color: palette.muted, fontSize: 13 }}>{label}</Text>
      <Text style={{ width: '52%' }} textStyle={{ color: palette.heading, fontSize: 13, fontWeight: '700', textAlign: 'right' }}>{String(value ?? '—')}</Text>
    </Row>
  );
  const action = (label: string, onPress: () => void, disabled = busy) => (
    <Button label={label} variant="outlined" disabled={disabled} style={{ width: '100%', paddingVertical: 11, borderRadius: 12, borderColor: palette.border }} onPress={onPress} />
  );
  const field = (value: NativeStringState, placeholder: string, secureTextEntry = false) => (
    <TextInput value={value as any} onChangeText={(next) => value.set(next)} placeholder={placeholder} placeholderTextColor={palette.muted} secureTextEntry={secureTextEntry} style={{ width: '100%', padding: 12, backgroundColor: palette.input, borderRadius: 10, borderWidth: 1, borderColor: palette.border }} textStyle={{ color: palette.text, fontSize: 14 }} />
  );

  if (activeCallId && callStatus === 'accepted') {
    return <SupportVoiceCall callId={activeCallId} token={token} apiRequest={apiRequest} palette={palette} onEnd={() => { setActiveCallId(null); setCallStatus('Call ended.'); }} />;
  }

  return (
    <Column spacing={14} style={{ width: '100%' }}>
      <Row alignment="center" spacing={6} style={{ width: '100%' }}>
        {(['home', 'usage', 'payments', 'support', 'account'] as ClientTab[]).map((item) => (
          <Button key={item} label={item === 'home' ? 'Home' : item === 'usage' ? 'Usage' : item === 'payments' ? 'Payments' : item === 'support' ? 'Support' : 'Account'} variant={tab === item ? 'filled' : 'outlined'} style={{ width: '20%', paddingHorizontal: 2, paddingVertical: 9 }} onPress={() => void openTab(item)} />
        ))}
      </Row>
      {error ? <Text textStyle={{ color: palette.red, fontSize: 13 }}>{error}</Text> : null}
      {notice ? <Text textStyle={{ color: palette.green, fontSize: 13 }}>{notice}</Text> : null}

      {tab === 'home' ? (
        <>
          {card(<>
            {heading('Internet service')}
            {metric('PPPoE username', dashboard.service?.username)}
            {metric('Connection status', dashboard.service?.ppp_status || dashboard.customer?.status)}
            {metric('Package', dashboard.package?.name)}
            {metric('Expiry date', dashboard.billing?.expiry_date)}
          </>)}
          {card(<>
            {heading('Billing summary')}
            {metric('Monthly rent', `৳${Number(dashboard.billing?.monthly_rent ?? 0).toFixed(2)}`)}
            {metric('Paid amount', `৳${Number(dashboard.billing?.paid_amount ?? 0).toFixed(2)}`)}
            {metric('Current due', `৳${Number(dashboard.billing?.due_amount ?? 0).toFixed(2)}`)}
            {metric('Advance credit', `৳${Number(dashboard.billing?.advance ?? 0).toFixed(2)}`)}
          </>)}
          {card(<>{heading('Personal information')}{metric('Name', dashboard.customer?.name)}{metric('Mobile', dashboard.customer?.mobile)}{metric('Email', dashboard.customer?.email)}</>)}
          {action('Refresh account', onRefresh)}
        </>
      ) : null}

      {tab === 'usage' ? card(<>
        {heading('Live internet usage')}
        {metric('Connection', traffic?.online ? 'Online' : traffic ? 'Offline' : 'Not loaded')}
        {metric('Download', `${Number(traffic?.download_mb ?? 0).toFixed(2)} MB`)}
        {metric('Upload', `${Number(traffic?.upload_mb ?? 0).toFixed(2)} MB`)}
        {metric('Download rate', `${(Number(traffic?.download_bits_per_second ?? 0) / 1000000).toFixed(2)} Mbps`)}
        {metric('Upload rate', `${(Number(traffic?.upload_bits_per_second ?? 0) / 1000000).toFixed(2)} Mbps`)}
        {caption(traffic?.timestamp ? `Last updated: ${new Date(traffic.timestamp).toLocaleString()}` : 'Traffic is read from your authenticated PPPoE account.')}
        {action(busy ? 'Refreshing…' : 'Refresh live usage', () => void refreshTraffic())}
      </>) : null}

      {tab === 'payments' ? (
        <>
          {card(<>
            {heading('Submit payment reference')}
            {field(amount, 'Amount (BDT)')}
            {field(paymentMethod, 'Method: bkash, nagad, rocket, bank, cash')}
            {field(paymentReference, 'Transaction reference')}
            {field(paymentNote, 'Note (optional)')}
            {caption('Submission stays pending until staff verifies it. It does not directly change your paid balance.')}
            {action('Submit for verification', () => void submitPaymentReference())}
          </>)}
          {card(<>
            {heading('Payment history')}
            {payments.length ? payments.map((item) => <Column key={item.id} spacing={2}>{metric(`Invoice #${item.invoice_number ?? item.invoice_no ?? item.id}`, `৳${Number(item.amount ?? 0).toFixed(2)}`)}{caption(`${item.date ?? item.collection_date ?? ''} · ${item.payment_method ?? ''} · ${item.payment_status ?? ''}`)}</Column>) : caption('No posted payments found.')}
          </>)}
          {card(<>
            {heading('Submitted references')}
            {submissions.length ? submissions.map((item) => <Column key={item.id} spacing={2}>{metric(`#${item.id} · ${item.payment_method}`, `৳${Number(item.amount ?? 0).toFixed(2)}`)}{caption(`${item.transaction_reference ?? 'No reference'} · ${item.status}`)}</Column>) : caption('No pending payment submissions.')}
          </>)}
        </>
      ) : null}

      {tab === 'support' ? (
        <>
          {card(<>
            {heading('Open a Support ticket')}
            {field(ticketSubject, 'Subject')}
            {field(ticketMessage, 'Describe your issue')}
            {action('Create Support ticket', () => void createTicket())}
          </>)}
          {card(<>
            {heading(selectedTicket ? `Ticket ${selectedTicket.ticket_no ?? '#' + selectedTicket.id}` : 'Your Support tickets')}
            {selectedTicket ? <>
              {messages.map((item) => <Column key={item.id} spacing={2}>{caption(`${item.sender_type ?? 'Support'} · ${item.created_at ?? ''}`)}<Text textStyle={{ color: palette.text, fontSize: 14 }}>{item.message}</Text></Column>)}
              {field(replyMessage, 'Write a reply')}
              {action('Send reply', () => void sendReply())}
              {action('Start voice call', () => void requestCall())}
              {callStatus ? caption(callStatus === 'accepted' ? 'Connecting voice…' : callStatus) : null}
              {action('Back to ticket list', () => { setSelectedTicket(null); setMessages([]); setCallStatus(''); })}
            </> : tickets.length ? tickets.map((item) => action(`${item.ticket_no ?? '#' + item.id} · ${item.subject} · ${item.status}`, () => void openTicket(item))) : caption('No Support tickets yet.')}
          </>)}
        </>
      ) : null}

      {tab === 'account' ? (
        <>
          {card(<>{heading('Account details')}{metric('Customer ID', dashboard.customer?.customer_id)}{metric('Name', dashboard.customer?.name)}{metric('Mobile', dashboard.customer?.mobile)}{metric('Email', dashboard.customer?.email)}{metric('Address', dashboard.customer?.address)}</>)}
          {card(<>
            {heading('Request a package change')}
            {packages.length ? packages.map((item) => action(`${item.name} · ৳${Number(item.price ?? 0).toFixed(2)}${item.is_current ? ' · Current' : ''}`, () => selectedPackageId.set(String(item.id)), item.is_current || busy)) : caption('No packages are available for this router.')}
            {selectedPackageId.get() ? caption(`Selected package ID: ${selectedPackageId.get()}`) : null}
            {field(packageNote, 'Note (optional)')}
            {action('Submit package request', () => void submitPackageRequest())}
          </>)}
          {card(<>{heading('Package request history')}{packageRequests.length ? packageRequests.map((item) => <Column key={item.id} spacing={2}>{metric(item.requested_package, item.status)}{caption(item.review_note || item.customer_note || item.created_at || '')}</Column>) : caption('No package-change requests.')}</>)}
          {action('Sign out', onSignOut)}
        </>
      ) : null}
    </Column>
  );
}
