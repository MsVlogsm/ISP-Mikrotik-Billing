import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, PermissionsAndroid, Platform, Pressable, Text, View } from 'react-native';
import { AndroidAudioTypePresets, AudioSession } from '@livekit/react-native';
import { Room } from 'livekit-client';

type ApiRequest = (
  path: string,
  options?: { token?: string; method?: string; body?: Record<string, unknown> },
) => Promise<Record<string, any>>;

type Props = {
  callId: number;
  token: string;
  apiRequest: ApiRequest;
  palette: {
    background: string;
    card: string;
    text: string;
    heading: string;
    muted: string;
    border: string;
    blue: string;
    green: string;
    red: string;
  };
  onEnd: () => void;
};

export function SupportVoiceCall({ callId, token, apiRequest, palette, onEnd }: Props) {
  const roomRef = useRef<Room | null>(null);
  const [status, setStatus] = useState('Connecting to X-Link Support…');
  const [connected, setConnected] = useState(false);
  const [muted, setMuted] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let mounted = true;

    const connect = async () => {
      try {
        if (Platform.OS === 'android') {
          const permission = await PermissionsAndroid.request(
            PermissionsAndroid.PERMISSIONS.RECORD_AUDIO,
          );
          if (permission !== PermissionsAndroid.RESULTS.GRANTED) {
            throw new Error('Microphone permission is required for Support voice calls.');
          }
        }

        await AudioSession.configureAudio(
          Platform.OS === 'android'
            ? { android: { audioTypeOptions: AndroidAudioTypePresets.communication } }
            : {},
        );
        await AudioSession.startAudioSession();

        const credentials = await apiRequest('/mobile/v1/support/calls/' + callId + '/token', { token });
        if (!credentials.url || !credentials.token) {
          throw new Error(credentials.message || 'Voice service credentials are unavailable.');
        }

        const room = new Room();
        roomRef.current = room;
        await room.connect(String(credentials.url), String(credentials.token));
        await room.localParticipant.setMicrophoneEnabled(true);

        if (mounted) {
          setConnected(true);
          setStatus('Connected · X-Link Support');
        }
      } catch (error) {
        if (mounted) {
          setStatus(error instanceof Error ? error.message : 'Unable to connect the voice call.');
        }
      }
    };

    void connect();

    return () => {
      mounted = false;
      const room = roomRef.current;
      roomRef.current = null;
      if (room) void room.disconnect();
      void AudioSession.stopAudioSession();
    };
  }, [apiRequest, callId, token]);

  const toggleMute = async () => {
    const room = roomRef.current;
    if (!room || busy) return;
    setBusy(true);
    try {
      await room.localParticipant.setMicrophoneEnabled(muted);
      setMuted(!muted);
    } catch (error) {
      setStatus(error instanceof Error ? error.message : 'Microphone setting could not be changed.');
    } finally {
      setBusy(false);
    }
  };

  const endCall = async () => {
    if (busy) return;
    setBusy(true);
    try {
      await roomRef.current?.disconnect();
    } catch {
      // End the server-side call even if the local room is already disconnected.
    }
    try {
      await apiRequest('/mobile/v1/support/calls/' + callId, {
        token,
        method: 'PATCH',
        body: { action: 'end' },
      });
    } catch {
      // The local call is still closed if the status update cannot reach the server.
    }
    await AudioSession.stopAudioSession().catch(() => {});
    onEnd();
  };

  return (
    <View style={{ flex: 1, justifyContent: 'center', padding: 24, backgroundColor: palette.background }}>
      <View
        style={{
          padding: 24,
          gap: 18,
          borderRadius: 18,
          borderWidth: 1,
          borderColor: palette.border,
          backgroundColor: palette.card,
          alignItems: 'center',
        }}
      >
        <Text style={{ color: palette.blue, fontSize: 13, fontWeight: '800' }}>X-LINK SUPPORT CALL</Text>
        <Text style={{ color: palette.heading, fontSize: 23, fontWeight: '800' }}>Call #{callId}</Text>
        {connected ? null : <ActivityIndicator color={palette.blue} />}
        <Text style={{ color: connected ? palette.green : palette.muted, textAlign: 'center', fontSize: 14 }}>
          {status}
        </Text>
        <Pressable
          disabled={!connected || busy}
          onPress={() => void toggleMute()}
          style={{
            width: '100%',
            padding: 14,
            borderRadius: 12,
            borderWidth: 1,
            borderColor: palette.border,
            alignItems: 'center',
            opacity: connected && !busy ? 1 : 0.5,
          }}
        >
          <Text style={{ color: palette.text, fontWeight: '700' }}>
            {muted ? 'Unmute microphone' : 'Mute microphone'}
          </Text>
        </Pressable>
        <Pressable
          disabled={busy}
          onPress={() => void endCall()}
          style={{ width: '100%', padding: 14, borderRadius: 12, backgroundColor: palette.red, alignItems: 'center' }}
        >
          <Text style={{ color: '#FFFFFF', fontWeight: '800' }}>{busy ? 'Ending…' : 'End call'}</Text>
        </Pressable>
      </View>
    </View>
  );
}
