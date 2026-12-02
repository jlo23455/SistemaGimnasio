import { Injectable, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { map, tap } from 'rxjs';

export interface UsuarioSesion {
  id: number;
  gimnasio_id: number;
  rol_id: number;
  username: string;
  nombre_completo: string;
  rol: string;
}

export interface Credenciales {
  username: string;
  password: string;
}

interface Respuesta<T> {
  success: boolean;
  data: T;
  message?: string;
}

interface DatosLogin {
  token: string;
  expires_in: number;
  usuario: UsuarioSesion;
}

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly clave = 'sg_access_token';
  private readonly tokenState = signal<string | null>(localStorage.getItem(this.clave));
  readonly usuario = signal<UsuarioSesion | null>(null);

  get token(): string | null {
    const actual = this.tokenState();
    if (!actual) return null;
    if (this.estaExpirado(actual)) {
      this.cerrarSesion();
      return null;
    }
    return actual;
  }

  iniciarSesion(credenciales: Credenciales) {
    return this.http.post<Respuesta<DatosLogin>>('/api/auth/login', credenciales).pipe(
      map(respuesta => respuesta.data),
      tap(datos => {
        this.tokenState.set(datos.token);
        localStorage.setItem(this.clave, datos.token);
        this.usuario.set(datos.usuario);
      })
    );
  }

  consultarSesion() {
    return this.http.get<Respuesta<UsuarioSesion>>('/api/auth/me').pipe(
      map(respuesta => respuesta.data),
      tap(usuario => this.usuario.set(usuario))
    );
  }

  cerrarSesion(): void {
    this.tokenState.set(null);
    this.usuario.set(null);
    localStorage.removeItem(this.clave);
  }

  private estaExpirado(jwt: string): boolean {
    try {
      const segmento = jwt.split('.')[1];
      if (!segmento) return true;
      const b64 = segmento.replace(/-/g, '+').replace(/_/g, '/');
      const texto = atob(b64.padEnd(Math.ceil(b64.length / 4) * 4, '='));
      const payload = JSON.parse(texto) as { exp?: number };
      return typeof payload.exp !== 'number' || payload.exp * 1000 <= Date.now();
    } catch {
      return true;
    }
  }
}
