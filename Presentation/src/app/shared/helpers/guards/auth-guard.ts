import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { catchError, map, of } from 'rxjs';
import { AuthService } from '../../services/auth';

export const authGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  if (!auth.token) return router.createUrlTree(['/login']);
  if (auth.usuario()) return true;

  return auth.consultarSesion().pipe(
    map(() => true),
    catchError(() => of(router.createUrlTree(['/login'])))
  );
};
