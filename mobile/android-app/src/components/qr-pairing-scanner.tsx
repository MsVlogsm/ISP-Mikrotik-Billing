import { useRef } from 'react';
import {
  CameraView,
  useCameraPermissions,
  type BarcodeScanningResult,
} from 'expo-camera';
import {
  Pressable,
  StyleSheet,
  Text,
  View,
} from 'react-native';

type QrPairingScannerProps = {
  onScanned: (data: string) => void;
  onClose: () => void;
};

export function QrPairingScanner({ onScanned, onClose }: QrPairingScannerProps) {
  const [permission, requestPermission] = useCameraPermissions();
  const handled = useRef(false);

  const handleBarcodeScanned = (result: BarcodeScanningResult) => {
    if (handled.current) return;
    handled.current = true;
    onScanned(result.data);
  };

  return (
    <View style={styles.container}>
      <Text style={styles.title}>Connect X-Link Billing</Text>
      <Text style={styles.subtitle}>
        Scan the temporary activation QR code from the Admin Panel.
      </Text>

      {!permission ? (
        <Text style={styles.message}>Checking camera permission…</Text>
      ) : !permission.granted ? (
        <View style={styles.permissionPanel}>
          <Text style={styles.message}>
            Camera access is required to scan the server activation QR code.
          </Text>
          <Pressable style={styles.primaryButton} onPress={() => void requestPermission()}>
            <Text style={styles.primaryButtonText}>Allow Camera</Text>
          </Pressable>
        </View>
      ) : (
        <View style={styles.cameraFrame}>
          <CameraView
            style={styles.camera}
            facing="back"
            barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
            onBarcodeScanned={handleBarcodeScanned}
          />
          <View pointerEvents="none" style={styles.scanFrame} />
        </View>
      )}

      <Text style={styles.hint}>
        QR pairing only connects this phone to the billing server. You will still sign in with your own account.
      </Text>

      <Pressable style={styles.closeButton} onPress={onClose}>
        <Text style={styles.closeButtonText}>Cancel</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#000000',
    paddingHorizontal: 24,
    paddingTop: 64,
    paddingBottom: 36,
    alignItems: 'center',
    justifyContent: 'center',
  },
  title: {
    color: '#FFFFFF',
    fontSize: 24,
    fontWeight: '800',
    textAlign: 'center',
  },
  subtitle: {
    color: '#C7D0D9',
    fontSize: 14,
    textAlign: 'center',
    marginTop: 10,
    marginBottom: 28,
  },
  cameraFrame: {
    width: '100%',
    aspectRatio: 1,
    maxWidth: 340,
    overflow: 'hidden',
    borderRadius: 20,
    borderWidth: 2,
    borderColor: '#1D9BF0',
  },
  camera: {
    flex: 1,
  },
  scanFrame: {
    position: 'absolute',
    width: '72%',
    height: '72%',
    alignSelf: 'center',
    top: '14%',
    borderWidth: 3,
    borderColor: '#FFFFFF',
    borderRadius: 18,
  },
  permissionPanel: {
    width: '100%',
    maxWidth: 340,
    alignItems: 'center',
    gap: 18,
    padding: 24,
    borderRadius: 18,
    backgroundColor: '#16181C',
  },
  message: {
    color: '#E7E9EA',
    fontSize: 15,
    textAlign: 'center',
  },
  primaryButton: {
    backgroundColor: '#1D9BF0',
    paddingHorizontal: 24,
    paddingVertical: 13,
    borderRadius: 12,
  },
  primaryButtonText: {
    color: '#FFFFFF',
    fontWeight: '700',
  },
  hint: {
    color: '#8E979F',
    fontSize: 12,
    lineHeight: 18,
    textAlign: 'center',
    marginTop: 24,
    maxWidth: 340,
  },
  closeButton: {
    marginTop: 28,
    paddingHorizontal: 28,
    paddingVertical: 13,
  },
  closeButtonText: {
    color: '#E7E9EA',
    fontSize: 15,
    fontWeight: '700',
  },
});
