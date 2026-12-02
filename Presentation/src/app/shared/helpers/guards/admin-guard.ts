import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { catchError, map, of } from 'rxjs';
import { AuthService, UsuarioSesion } from '../../services/auth';

export const adminGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);
  if (!auth.token) return router.createUrlTree(['/login']);
  const autorizado = (usuario: UsuarioSesion) =>
    usuario.rol_id === 1 ? true : router.createUrlTree(['/dashboard']);
  const sesion = auth.usuario();
  if (sesion) return autorizado(sesion);
  return auth.consultarSesion().pipe(
    map(usuario => autorizado(usuario)),
    catchError(() => of(router.createUrlTree(['/login'])))
  );
};
