import { Component, inject, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { Router } from '@angular/router';
import { form, FormField, FormRoot, required } from '@angular/forms/signals';
import { firstValueFrom } from 'rxjs';
import { AuthService, Credenciales } from '../../shared/services/auth';

@Component({
  selector: 'app-login',
  imports: [FormField, FormRoot],
  templateUrl: './login.html',
  styleUrl: './login.css'
})
export class Login {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  readonly error = signal('');
  readonly modelo = signal<Credenciales>({ username: '', password: '' });
  readonly formulario = form(
    this.modelo,
    campos => {
      required(campos.username, { message: 'Ingresa tu usuario' });
      required(campos.password, { message: 'Ingresa tu contraseña' });
    },
    {
      submission: {
        action: async () => {
          this.error.set('');
         try {
              await firstValueFrom(this.auth.iniciarSesion(this.modelo()));
              await this.router.navigateByUrl('/dashboard');
              return undefined;
            } catch (error) {
            const mensaje = error instanceof HttpErrorResponse && error.status === 401
              ? 'Usuario o contraseña incorrectos.'
              : 'No fue posible iniciar sesión. Comprueba la conexión con Business.';
            this.error.set(mensaje);
            return { kind: 'serverError', message: mensaje };
          }
        }
      }
    }
  );
}
