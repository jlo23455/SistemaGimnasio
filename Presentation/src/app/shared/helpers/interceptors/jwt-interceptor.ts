import { inject } from '@angular/core';
import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { Router } from '@angular/router';
import { Capacitor } from '@capacitor/core';
import { catchError, throwError } from 'rxjs';
import { AuthService } from '../../services/auth';

// La direccion 10.0.2.2 es exclusiva del emulador Android.
// Para telefono fisico y produccion hay que configurar una API HTTPS accesible.
const EMULATOR_API_BASE = 'http://10.0.2.2:9001';

export const jwtInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith('/api/')) return next(req);

  const auth = inject(AuthService);
  const router = inject(Router);
  const destino = Capacitor.isNativePlatform() && Capacitor.getPlatform() === 'android'
    ? `${EMULATOR_API_BASE}${req.url}`
    : req.url;

  let solicitud = req.clone({ url: destino });
  if (req.url !== '/api/auth/login') {
    const token = auth.token;
    if (token) {
      solicitud = solicitud.clone({ setHeaders: { Authorization: `Bearer ${token}` } });
    }
  }

  return next(solicitud).pipe(
    catchError((error: HttpErrorResponse) => {
      if (error.status === 401 && req.url !== '/api/auth/login') {
        auth.cerrarSesion();
        void router.navigateByUrl('/login');
      }
      return throwError(() => error);
    })
  );
};
