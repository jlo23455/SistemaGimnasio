import type { CapacitorConfig } from '@capacitor/cli';

const config: CapacitorConfig = {
  appId: 'com.sistemagimnasio.app',
  appName: 'SistemaGimnasio',
  webDir: 'dist/presentation/browser',
  plugins: {
    // Solicitudes XHR nativas: evita las restricciones CORS de la WebView.
    CapacitorHttp: { enabled: true }
  }
};

export default config;
