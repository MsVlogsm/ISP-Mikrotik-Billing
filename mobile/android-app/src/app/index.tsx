import { useEffect, useRef, useState } from 'react';
import { Alert, NativeModules, useColorScheme } from 'react-native';
import * as Crypto from 'expo-crypto';
import * as Device from 'expo-device';
import Constants from 'expo-constants';
import * as SecureStore from 'expo-secure-store';
import { QrPairingScanner } from '../components/qr-pairing-scanner';
import { AdminDashboard } from '../components/admin-dashboard';
import {
  Button,
  Column,
  Host,
  Row,
  ScrollView,
  Text,
  TextInput,
  useNativeState,
} from '@expo/ui';

type AccountType = 'admin' | 'client';

type StoredSession = {
  token: string;
  accountType: AccountType;
  abilities: string[];
};

type BasicAuth = {
  username: string;
  password: string;
};

type ApiObject = Record<string, any>;

type PairingQrPayload = {
  apiBaseUrl: string;
  pairingId: string;
  pairingToken: string;
};

type AppUpdateManifest = {
  update_available?: boolean;
  latest_version_code?: number;
  latest_version_name?: string;
  mandatory?: boolean;
  release_notes?: string;
  sha256?: string;
  download_url?: string;
};

type XLinkApkUpdaterModule = {
  downloadAndInstall: (
    downloadUrl: string,
    expectedSha256: string,
    expectedVersionCode: number,
  ) => Promise<boolean>;
  openInstallPermissionSettings: () => Promise<boolean>;
};

class ApiError extends Error {
  status: number;

  constructor(status: number, message: string) {
    super(message);
    this.status = status;
  }
}

const API_BASE_URL = process.env.EXPO_PUBLIC_API_BASE_URL?.replace(/\/$/, '');
const API_SERVER_KEY = 'xlink_api_server';
const INSTALLATION_ID_KEY = 'xlink_installation_id';
const SESSION_KEY = 'xlink_secure_session';
const STAGING_AUTH_KEY = 'xlink_staging_basic_auth';
const APK_UPDATER = NativeModules.XLinkApkUpdater as XLinkApkUpdaterModule | undefined;

function isStagingApiUrl(value: string): boolean {
  try {
    return new URL(value).port === '8085';
  } catch {
    return false;
  }
}

async function getConfiguredApiBaseUrl(): Promise<string> {
  const savedApiBaseUrl = await SecureStore.getItemAsync(API_SERVER_KEY);
  const configuredApiBaseUrl = process.env.EXPO_PUBLIC_API_ENV === 'staging'
    ? API_BASE_URL || savedApiBaseUrl
    : savedApiBaseUrl || API_BASE_URL;
  return (configuredApiBaseUrl || '').replace(/\/$/, '');
}

async function getInstallationId(): Promise<string> {
  const savedInstallationId = await SecureStore.getItemAsync(INSTALLATION_ID_KEY);
  if (savedInstallationId) return savedInstallationId;

  const installationId = Crypto.randomUUID();
  await SecureStore.setItemAsync(INSTALLATION_ID_KEY, installationId);
  return installationId;
}

function parsePairingQr(rawValue: string): PairingQrPayload {
  let payload: ApiObject;
  try {
    payload = JSON.parse(rawValue) as ApiObject;
  } catch {
    throw new Error('This QR code is not a valid X-Link Billing activation code.');
  }

  if (
    payload.version !== 1 ||
    typeof payload.api_base_url !== 'string' ||
    typeof payload.pairing_id !== 'string' ||
    typeof payload.pairing_token !== 'string' ||
    typeof payload.expires_at !== 'string'
  ) {
    throw new Error('This QR code does not contain a supported X-Link activation session.');
  }

  let apiUrl: URL;
  try {
    apiUrl = new URL(payload.api_base_url);
  } catch {
    throw new Error('The QR code contains an invalid API server address.');
  }

  if (
    apiUrl.protocol !== 'https:' ||
    apiUrl.hostname !== 'bill.xlinkbd.net' ||
    apiUrl.port !== '' ||
    apiUrl.pathname.replace(/\/$/, '') !== '/api' ||
    apiUrl.search !== '' ||
    apiUrl.hash !== ''
  ) {
    throw new Error('Only the official X-Link Billing API server can be paired.');
  }

  if (!/^[0-9a-f-]{36}$/i.test(payload.pairing_id)) {
    throw new Error('The QR code contains an invalid pairing session ID.');
  }

  if (!/^[A-Za-z0-9]{64}$/.test(payload.pairing_token)) {
    throw new Error('The QR code contains an invalid pairing token.');
  }

  const expiresAt = Date.parse(payload.expires_at);
  if (!Number.isFinite(expiresAt) || expiresAt <= Date.now()) {
    throw new Error('This activation QR code has expired. Generate a new code in the Admin Panel.');
  }

  return {
    apiBaseUrl: 'https://bill.xlinkbd.net/api',
    pairingId: payload.pairing_id,
    pairingToken: payload.pairing_token,
  };
}

const colors = {
  light: {
    background: '#F3F6FA',
    card: '#FFFFFF',
    text: '#172B3A',
    heading: '#10283F',
    muted: '#647789',
    border: '#E2E9F0',
    blue: '#1D9BF0',
    green: '#16845B',
    red: '#C0392B',
    input: '#FFFFFF',
  },
  dark: {
    background: '#000000',
    card: '#16181C',
    text: '#E7E9EA',
    heading: '#E7E9EA',
    muted: '#8E979F',
    border: '#2F3336',
    blue: '#1D9BF0',
    green: '#00BA7C',
    red: '#F94B55',
    input: '#202327',
  },
};

function encodeBasicAuth(value: string): string {
  return btoa(unescape(encodeURIComponent(value)));
}

async function apiRequest(
  path: string,
  options: {
    method?: string;
    body?: ApiObject;
    token?: string;
    basicAuth?: BasicAuth | null;
    baseUrl?: string;
  } = {},
): Promise<ApiObject> {
  const apiBaseUrl = options.baseUrl ?? await getConfiguredApiBaseUrl();
  if (!apiBaseUrl) {
    throw new Error('The API base URL is not configured. Scan the activation QR code or configure the development API URL.');
  }

  const headers: Record<string, string> = {
    Accept: 'application/json',
  };

  if (options.body) {
    headers['Content-Type'] = 'application/json';
  }

  const stagingAuth = isStagingApiUrl(apiBaseUrl)
    ? options.basicAuth ?? (await SecureStore.getItemAsync(STAGING_AUTH_KEY)
      .then((value) => value ? JSON.parse(value) as BasicAuth : null))
    : null;

  if (stagingAuth) {
    headers.Authorization = `Basic ${encodeBasicAuth(
      `${stagingAuth.username}:${stagingAuth.password}`,
    )}`;
  }

  if (options.token) {
    headers['X-App-Authorization'] = `Bearer ${options.token}`;
  }

  const response = await fetch(`${apiBaseUrl}${path}`, {
    method: options.method ?? 'GET',
    headers,
    body: options.body ? JSON.stringify(options.body) : undefined,
  });

  const responseText = await response.text();
  let payload: ApiObject = {};

  try {
    payload = responseText ? JSON.parse(responseText) : {};
  } catch {
    payload = {};
  }

  if (!response.ok) {
    const message =
      typeof payload.message === 'string'
        ? payload.message
        : response.status === 401
          ? 'Authentication failed. Check the staging access and account credentials.'
          : `Request failed (HTTP ${response.status}).`;
    throw new ApiError(response.status, message);
  }

  if (payload.success === false) {
    throw new ApiError(response.status, payload.message || 'The request was not accepted.');
  }

  return payload;
}

async function loadAccountData(
  session: StoredSession,
): Promise<ApiObject> {
  if (session.accountType === 'client') {
    return apiRequest('/portal/v1/dashboard', { token: session.token });
  }

  try {
    const [routers, olts, onus] = await Promise.all([
      apiRequest('/v1/network/routers', { token: session.token }),
      apiRequest('/v1/network/olts', { token: session.token }),
      apiRequest('/v1/network/onus?per_page=100', { token: session.token }),
    ]);

    return {
      routers: routers.data ?? [],
      olts: olts.data ?? [],
      onus: onus.data ?? [],
      network_access: true,
    };
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) {
      return {
        routers: [],
        olts: [],
        onus: [],
        network_access: false,
      };
    }
    throw error;
  }
}

function money(value: unknown): string {
  const amount = Number(value ?? 0);
  return `৳${Number.isFinite(amount) ? amount.toLocaleString('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }) : '0.00'}`;
}

export default function HomeScreen() {
  const systemScheme = useColorScheme();
  const dark = systemScheme === 'dark';
  const palette = dark ? colors.dark : colors.light;

  const login = useNativeState('');
  const password = useNativeState('');
  const stagingUsername = useNativeState('');
  const stagingPassword = useNativeState('');

  const [ready, setReady] = useState(false);
  const [apiBaseUrl, setApiBaseUrl] = useState(API_BASE_URL || '');
  const [scannerVisible, setScannerVisible] = useState(false);
  const [session, setSession] = useState<StoredSession | null>(null);
  const [dashboard, setDashboard] = useState<ApiObject | null>(null);
  const [busy, setBusy] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [notice, setNotice] = useState('');
  const scanInProgress = useRef(false);
  const stagingAuthRequired = isStagingApiUrl(apiBaseUrl);

  useEffect(() => {
    if (!ready || !apiBaseUrl || isStagingApiUrl(apiBaseUrl) || !APK_UPDATER) return;

    let active = true;
    const checkForAppUpdate = async () => {
      try {
        const versionCode = Number(Constants.expoConfig?.android?.versionCode ?? 1);
        const update = await apiRequest(
          `/mobile/v1/app-updates/check?track=production&package_name=bd.xlink.billing&version_code=${versionCode}`,
          { baseUrl: apiBaseUrl },
        ) as AppUpdateManifest;

        if (!active || !update.update_available) return;
        if (
          typeof update.latest_version_code !== 'number' ||
          update.latest_version_code <= versionCode ||
          typeof update.download_url !== 'string' ||
          typeof update.sha256 !== 'string'
        ) {
          return;
        }

        const versionName = update.latest_version_name || 'New version';
        const releaseNotes = update.release_notes || 'A new X-Link Billing version is available.';
        Alert.alert(
          update.mandatory ? 'Required app update' : 'App update available',
          `Version ${versionName}\n\n${releaseNotes}`,
          [
            ...(!update.mandatory ? [{ text: 'Later', style: 'cancel' as const }] : []),
            {
              text: 'Download and update',
              onPress: () => {
                void APK_UPDATER.downloadAndInstall(
                  update.download_url!,
                  update.sha256!,
                  update.latest_version_code!,
                ).catch((error: unknown) => {
                  const code = (error as { code?: string })?.code;
                  if (code === 'INSTALL_PERMISSION_REQUIRED') {
                    Alert.alert(
                      'Allow app updates',
                      'Android requires permission to install updates from X-Link Billing. Open the next settings screen and enable Allow from this source.',
                      [
                        { text: 'Cancel', style: 'cancel' },
                        {
                          text: 'Open settings',
                          onPress: () => void APK_UPDATER.openInstallPermissionSettings(),
                        },
                      ],
                    );
                  } else {
                    Alert.alert(
                      'Update failed',
                      error instanceof Error ? error.message : 'The APK could not be verified or installed.',
                    );
                  }
                });
              },
            },
          ],
          { cancelable: !update.mandatory },
        );
      } catch {
        // Update checks must not block sign-in or normal app use.
      }
    };

    void checkForAppUpdate();
    return () => {
      active = false;
    };
  }, [ready, apiBaseUrl]);

  useEffect(() => {
    let active = true;

    const restoreSession = async () => {
      try {
        const savedApiBaseUrl = await getConfiguredApiBaseUrl();
        if (active) setApiBaseUrl(savedApiBaseUrl);

        if (isStagingApiUrl(savedApiBaseUrl)) {
          const savedBasicAuth = await SecureStore.getItemAsync(STAGING_AUTH_KEY);
          if (savedBasicAuth) {
            const credentials = JSON.parse(savedBasicAuth) as BasicAuth;
            stagingUsername.set(credentials.username);
            stagingPassword.set(credentials.password);
          }
        }

        const savedSession = await SecureStore.getItemAsync(SESSION_KEY);
        if (savedSession) {
          let parsed: StoredSession;
          try {
            parsed = JSON.parse(savedSession) as StoredSession;
          } catch {
            await SecureStore.deleteItemAsync(SESSION_KEY);
            throw new Error('The saved session was invalid. Please sign in again.');
          }

          if (
            !parsed ||
            typeof parsed !== 'object' ||
            typeof parsed.token !== 'string' ||
            !parsed.token ||
            (parsed.accountType !== 'admin' && parsed.accountType !== 'client')
          ) {
            await SecureStore.deleteItemAsync(SESSION_KEY);
            throw new Error('The saved session was invalid. Please sign in again.');
          }

          const restoredSession: StoredSession = {
            ...parsed,
            abilities: Array.isArray(parsed.abilities)
              ? parsed.abilities.filter((ability): ability is string => typeof ability === 'string')
              : [],
          };
          const accountData = await loadAccountData(restoredSession);
          if (active) {
            setSession(restoredSession);
            setDashboard(accountData);
          }
        }
      } catch (error) {
        if (active) {
          if (error instanceof ApiError && error.status === 401) {
            await SecureStore.deleteItemAsync(SESSION_KEY);
            setErrorMessage('Your session has expired. Please sign in again.');
          } else {
            setErrorMessage(error instanceof Error ? error.message : 'Unable to restore the session.');
          }
        }
      } finally {
        if (active) setReady(true);
      }
    };

    void restoreSession();
    return () => {
      active = false;
    };
  }, [stagingPassword, stagingUsername]);

  const refreshDashboard = async (currentSession: StoredSession) => {
    setBusy(true);
    setErrorMessage('');
    try {
      const accountData = await loadAccountData(currentSession);
      setDashboard(accountData);
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        await SecureStore.deleteItemAsync(SESSION_KEY);
        setSession(null);
        setDashboard(null);
        setErrorMessage('Your session has expired. Please sign in again.');
      } else {
        setErrorMessage(error instanceof Error ? error.message : 'Unable to load your account.');
      }
    } finally {
      setBusy(false);
    }
  };

  const signIn = async () => {
    const username = login.get().trim();
    const accountPassword = password.get();
    const basicUser = stagingUsername.get().trim();
    const basicPass = stagingPassword.get();
    const apiBaseUrl = await getConfiguredApiBaseUrl();

    if (!username || !accountPassword) {
      setErrorMessage('Enter your Admin email or PPPoE username and password.');
      return;
    }

    const requiresStagingAuth = isStagingApiUrl(apiBaseUrl);
    if (requiresStagingAuth && (!basicUser || !basicPass)) {
      setErrorMessage('Enter the Staging Basic Auth username and password.');
      return;
    }

    if (!apiBaseUrl) {
      setErrorMessage('The API server is not configured. Scan the activation QR code to connect.');
      return;
    }

    setBusy(true);
    setErrorMessage('');
    setNotice('');

    const basicAuth = requiresStagingAuth ? { username: basicUser, password: basicPass } : null;

    try {
      if (basicAuth) {
        await SecureStore.setItemAsync(STAGING_AUTH_KEY, JSON.stringify(basicAuth));
      } else {
        await SecureStore.deleteItemAsync(STAGING_AUTH_KEY);
      }

      const response = await apiRequest('/mobile/v1/auth/login', {
        method: 'POST',
        body: {
          login: username,
          password: accountPassword,
          device_name: 'X-Link Android',
        },
        basicAuth,
        baseUrl: apiBaseUrl,
      });
      setApiBaseUrl(apiBaseUrl);

      const token = response.access_token;
      const accountType = response.account_type;

      if (
        typeof token !== 'string' ||
        (accountType !== 'admin' && accountType !== 'client')
      ) {
        throw new Error('The server returned an unsupported login response.');
      }

      const abilities = Array.isArray(response.abilities)
        ? response.abilities.filter((ability: unknown): ability is string => typeof ability === 'string')
        : [];
      const nextSession: StoredSession = { token, accountType, abilities };
      const accountData = await loadAccountData(nextSession);
      await SecureStore.setItemAsync(SESSION_KEY, JSON.stringify(nextSession));
      setSession(nextSession);
      setDashboard(accountData);
    } catch (error) {
      setErrorMessage(error instanceof Error ? error.message : 'Unable to sign in.');
    } finally {
      setBusy(false);
    }
  };

  const handleQrScanned = async (rawValue: string) => {
    if (scanInProgress.current) return;
    scanInProgress.current = true;
    setScannerVisible(false);
    setBusy(true);
    setErrorMessage('');
    setNotice('');

    try {
      const pairing = parsePairingQr(rawValue);
      const installationId = await getInstallationId();

      const response = await apiRequest('/mobile/v1/devices/pair', {
        method: 'POST',
        baseUrl: pairing.apiBaseUrl,
        basicAuth: null,
        body: {
          pairing_id: pairing.pairingId,
          pairing_token: pairing.pairingToken,
          installation_id: installationId,
          device_name: Device.modelName || 'X-Link Android',
          manufacturer: Device.manufacturer,
          model: Device.modelName,
          platform: 'android',
          os_version: Device.osVersion,
          app_version: Constants.expoConfig?.version || '1.0.0',
        },
      });

      if (response.api_base_url !== 'https://bill.xlinkbd.net/api') {
        throw new Error('The server returned an unexpected API address. The phone was not connected.');
      }

      await SecureStore.setItemAsync(API_SERVER_KEY, pairing.apiBaseUrl);
      await SecureStore.deleteItemAsync(STAGING_AUTH_KEY);
      await SecureStore.deleteItemAsync(SESSION_KEY);
      stagingUsername.set('');
      stagingPassword.set('');
      setApiBaseUrl(pairing.apiBaseUrl);
      setSession(null);
      setDashboard(null);
      setNotice('X-Link Billing is connected to the production server. Sign in with your own account to continue.');
    } catch (error) {
      setErrorMessage(error instanceof Error ? error.message : 'Unable to connect this device to X-Link Billing.');
    } finally {
      setBusy(false);
      scanInProgress.current = false;
    }
  };

  const openQrScanner = () => {
    scanInProgress.current = false;
    setErrorMessage('');
    setNotice('');
    setScannerVisible(true);
  };

  const signOut = async () => {
    if (session) {
      try {
        const path =
          session.accountType === 'admin'
            ? '/mobile/v1/auth/logout'
            : '/portal/v1/auth/logout';
        await apiRequest(path, { method: 'POST', body: {}, token: session.token });
      } catch {
        // Clear the local session even when the server cannot be reached.
      }
    }

    await SecureStore.deleteItemAsync(SESSION_KEY);
    await SecureStore.deleteItemAsync(STAGING_AUTH_KEY);
    login.set('');
    password.set('');
    stagingUsername.set('');
    stagingPassword.set('');
    setSession(null);
    setDashboard(null);
    setErrorMessage('');
    setNotice('You have been signed out.');
  };

  const metric = (label: string, value: string, highlight = false) => (
    <Row
      alignment="center"
      spacing={12}
      style={{ width: '100%', paddingVertical: 8 }}
    >
      <Text
        style={{ width: '48%' }}
        textStyle={{ color: palette.muted, fontSize: 14 }}
      >
        {label}
      </Text>
      <Text
        style={{ width: '52%' }}
        textStyle={{
          color: highlight ? palette.red : palette.heading,
          fontSize: 15,
          fontWeight: '600',
          textAlign: 'right',
        }}
      >
        {value || '—'}
      </Text>
    </Row>
  );

  const card = (children: React.ReactNode) => (
    <Column
      spacing={8}
      style={{
        width: '100%',
        padding: 18,
        backgroundColor: palette.card,
        borderRadius: 18,
        borderWidth: 1,
        borderColor: palette.border,
      }}
    >
      {children}
    </Column>
  );

  const screen = !ready ? (
    <Column alignment="center" spacing={12} style={{ width: '100%', paddingVertical: 80 }}>
      <Text textStyle={{ color: palette.heading, fontSize: 22, fontWeight: '700' }}>
        X-LINK BILLING
      </Text>
      <Text textStyle={{ color: palette.muted, fontSize: 14 }}>
        Restoring secure session…
      </Text>
    </Column>
  ) : session && dashboard ? (
    <Column spacing={16} style={{ width: '100%' }}>
      <Column spacing={5}>
        <Text textStyle={{ color: palette.blue, fontSize: 13, fontWeight: '800' }}>
          X-LINK BILLING
        </Text>
        <Text textStyle={{ color: palette.heading, fontSize: 27, fontWeight: '800' }}>
          {session.accountType === 'admin' ? 'Admin / NOC' : `Hello, ${dashboard.customer?.name || 'Customer'}`}
        </Text>
        <Text textStyle={{ color: palette.muted, fontSize: 14 }}>
          {session.accountType === 'admin'
            ? 'Network operations workspace'
            : dashboard.customer?.customer_id || 'Customer portal'}
        </Text>
      </Column>

      {session.accountType === 'client' ? (
        <>
          {card(
            <>
              <Text textStyle={{ color: palette.muted, fontSize: 12, fontWeight: '800' }}>
                INTERNET SERVICE
              </Text>
              <Text textStyle={{ color: palette.heading, fontSize: 20, fontWeight: '700' }}>
                {dashboard.service?.username || 'PPPoE account'}
              </Text>
              <Text textStyle={{ color: palette.green, fontSize: 14, fontWeight: '700' }}>
                {`Service status: ${dashboard.service?.ppp_status || dashboard.customer?.status || 'Unknown'}`}
              </Text>
              {dashboard.service?.profile ? (
                <Text textStyle={{ color: palette.muted, fontSize: 14 }}>
                  {`PPPoE profile: ${dashboard.service.profile}`}
                </Text>
              ) : null}
              {dashboard.package?.name ? (
                <Text textStyle={{ color: palette.muted, fontSize: 14 }}>
                  {`Package: ${dashboard.package.name}`}
                </Text>
              ) : null}
            </>,
          )}

          {card(
            <>
              <Text textStyle={{ color: palette.muted, fontSize: 12, fontWeight: '800' }}>
                PERSONAL INFORMATION
              </Text>
              {metric('Customer', dashboard.customer?.name || '—')}
              {metric('Mobile', dashboard.customer?.mobile || '—')}
              {metric('Email', dashboard.customer?.email || '—')}
              {metric('Address', dashboard.customer?.address || '—')}
            </>,
          )}

          {card(
            <>
              <Text textStyle={{ color: palette.muted, fontSize: 12, fontWeight: '800' }}>
                BILLING SUMMARY
              </Text>
              {metric('Billing type', dashboard.billing?.type || '—')}
              {metric('Monthly rent', money(dashboard.billing?.monthly_rent))}
              {metric('Previous due', money(dashboard.billing?.previous_due))}
              {metric('Discount', money(dashboard.billing?.discount))}
              {metric('Advance credit', money(dashboard.billing?.advance))}
              {metric('VAT', money(dashboard.billing?.vat))}
              {metric('Total bill', money(dashboard.billing?.total_amount))}
              {metric('Paid amount', money(dashboard.billing?.paid_amount))}
              {metric('Due amount', money(dashboard.billing?.due_amount), true)}
              <Text textStyle={{ color: palette.muted, fontSize: 13 }}>
                {`Expiry date: ${dashboard.billing?.expiry_date || 'Not available'}`}
              </Text>
            </>,
          )}
        </>
      ) : (
        <AdminDashboard
          token={session.token}
          dashboard={dashboard}
          canCollectPayments={session.abilities.includes('payments:collect')}
          canReadCustomers={session.abilities.includes('api:customers:read')}
          canManagePackageRequests={session.abilities.includes('customer:package-requests:manage')}
          canReadNetwork={session.abilities.includes('network:read')}
          supportOnly={session.abilities.includes('support:only')}
          palette={palette}
          apiRequest={apiRequest}
          onRefresh={() => void refreshDashboard(session)}
          onSignOut={() => void signOut()}
        />
      )}

      {session.accountType === 'client' ? (
        <>
          {errorMessage ? (
            <Text textStyle={{ color: palette.red, fontSize: 14 }}>
              {errorMessage}
            </Text>
          ) : null}

          <Button
            label={busy ? 'Refreshing…' : 'Refresh account'}
            variant="outlined"
            disabled={busy}
            style={{ width: '100%', paddingVertical: 14, borderRadius: 12, borderColor: palette.border }}
            onPress={() => void refreshDashboard(session)}
          />
          <Button
            label="Sign out"
            variant="text"
            style={{ width: '100%', paddingVertical: 12 }}
            onPress={() => void signOut()}
          />
        </>
      ) : null}
    </Column>
  ) : (
    <Column spacing={16} style={{ width: '100%' }}>
      <Column alignment="center" spacing={8} style={{ width: '100%', paddingVertical: 24 }}>
        <Text
          style={{ backgroundColor: palette.heading, padding: 16, borderRadius: 18 }}
          textStyle={{ color: '#FFFFFF', fontSize: 23, fontWeight: '900' }}
        >
          XL
        </Text>
        <Text textStyle={{ color: palette.heading, fontSize: 27, fontWeight: '900' }}>
          X-LINK BILLING
        </Text>
        <Text
          textStyle={{ color: palette.muted, fontSize: 14, textAlign: 'center' }}
        >
          One app for ISP Admin / NOC and Customers
        </Text>
      </Column>

      {card(
        <>
          <Text textStyle={{ color: palette.heading, fontSize: 20, fontWeight: '800' }}>
            Sign in to your account
          </Text>
          <Text textStyle={{ color: palette.muted, fontSize: 13 }}>
            Client: use your PPPoE username. Admin / NOC: use your approved staff email.
          </Text>
          <Button
            label="Scan QR Code to Connect"
            disabled={busy}
            style={{
              width: '100%',
              paddingVertical: 14,
              borderRadius: 12,
              backgroundColor: palette.blue,
            }}
            onPress={openQrScanner}
          />
          <Text textStyle={{ color: palette.muted, fontSize: 12 }}>
            {apiBaseUrl ? `API Server: ${apiBaseUrl}` : 'Server not connected — scan the Admin QR code.'}
          </Text>

          <Text textStyle={{ color: palette.heading, fontSize: 14, fontWeight: '700' }}>
            Admin email or PPPoE username
          </Text>
          <TextInput
            value={login}
            onChangeText={(value) => login.set(value)}
            placeholder="Email or PPPoE username"
            placeholderTextColor={palette.muted}
            autoCapitalize="none"
            autoCorrect={false}
            returnKeyType="next"
            style={{
              width: '100%',
              padding: 14,
              backgroundColor: palette.input,
              borderRadius: 12,
              borderWidth: 1,
              borderColor: palette.border,
            }}
            textStyle={{ color: palette.text, fontSize: 16 }}
          />

          <Text textStyle={{ color: palette.heading, fontSize: 14, fontWeight: '700' }}>
            Account password
          </Text>
          <TextInput
            value={password}
            onChangeText={(value) => password.set(value)}
            placeholder="Password"
            placeholderTextColor={palette.muted}
            secureTextEntry
            autoCapitalize="none"
            autoCorrect={false}
            returnKeyType="done"
            style={{
              width: '100%',
              padding: 14,
              backgroundColor: palette.input,
              borderRadius: 12,
              borderWidth: 1,
              borderColor: palette.border,
            }}
            textStyle={{ color: palette.text, fontSize: 16 }}
          />

          {stagingAuthRequired ? (
            <>
          <Text textStyle={{ color: palette.blue, fontSize: 12, fontWeight: '800' }}>
            STAGING GATE · DEBUG ACCESS
          </Text>
          <Text textStyle={{ color: palette.muted, fontSize: 12 }}>
            These credentials protect the staging API. They are stored in encrypted device storage and are not sent to the production site.
          </Text>

          <Text textStyle={{ color: palette.heading, fontSize: 14, fontWeight: '700' }}>
            Staging Basic Auth username
          </Text>
          <TextInput
            value={stagingUsername}
            onChangeText={(value) => stagingUsername.set(value)}
            placeholder="Staging Basic Auth username"
            placeholderTextColor={palette.muted}
            autoCapitalize="none"
            autoCorrect={false}
            style={{
              width: '100%',
              padding: 14,
              backgroundColor: palette.input,
              borderRadius: 12,
              borderWidth: 1,
              borderColor: palette.border,
            }}
            textStyle={{ color: palette.text, fontSize: 16 }}
          />

          <Text textStyle={{ color: palette.heading, fontSize: 14, fontWeight: '700' }}>
            Staging Basic Auth password
          </Text>
          <TextInput
            value={stagingPassword}
            onChangeText={(value) => stagingPassword.set(value)}
            placeholder="Staging Basic Auth password"
            placeholderTextColor={palette.muted}
            secureTextEntry
            autoCapitalize="none"
            autoCorrect={false}
            style={{
              width: '100%',
              padding: 14,
              backgroundColor: palette.input,
              borderRadius: 12,
              borderWidth: 1,
              borderColor: palette.border,
            }}
            textStyle={{ color: palette.text, fontSize: 16 }}
          />
            </>
          ) : null}

          {errorMessage ? (
            <Text textStyle={{ color: palette.red, fontSize: 14 }}>
              {errorMessage}
            </Text>
          ) : null}
          {notice ? (
            <Text textStyle={{ color: palette.green, fontSize: 14 }}>
              {notice}
            </Text>
          ) : null}

          <Button
            label={busy ? 'Signing in…' : 'Sign in'}
            disabled={busy}
            style={{
              width: '100%',
              paddingVertical: 15,
              borderRadius: 12,
              backgroundColor: palette.blue,
            }}
            onPress={() => void signIn()}
          />
        </>,
      )}

      <Text textStyle={{ color: palette.muted, fontSize: 12, textAlign: 'center' }}>
        {apiBaseUrl || 'API server not connected'}
      </Text>
    </Column>
  );

  if (scannerVisible) {
    return (
      <QrPairingScanner
        onScanned={handleQrScanned}
        onClose={() => setScannerVisible(false)}
      />
    );
  }

  return (
    <Host
      colorScheme={dark ? 'dark' : 'light'}
      style={{ width: '100%', height: '100%', backgroundColor: palette.background }}
    >
      <ScrollView
        direction="vertical"
        showsIndicators={false}
        style={{ width: '100%', height: '100%', backgroundColor: palette.background }}
      >
        <Column
          spacing={20}
          style={{
            width: '100%',
            paddingHorizontal: 22,
            paddingTop: 38,
            paddingBottom: 42,
            backgroundColor: palette.background,
          }}
        >
          {screen}
        </Column>
      </ScrollView>
    </Host>
  );
}
