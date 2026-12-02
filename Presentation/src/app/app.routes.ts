import { Routes } from '@angular/router';
import { authGuard } from './shared/helpers/guards/auth-guard';
import { Login } from './components/login/login';
import { Dashboard } from './components/dashboard/dashboard';
import { Gestion } from './components/gestion/gestion';
import { Operaciones } from './components/operaciones/operaciones';
import { Reportes } from './components/reportes/reportes';
import { Bitacora } from './components/bitacora/bitacora';
import { adminGuard } from './shared/helpers/guards/admin-guard';

import { Entrenamiento } from './components/entrenamiento/entrenamiento';

export const routes: Routes = [
  { path: 'login', component: Login, title: 'Ingresar | SistemaGimnasio' },
  { path: 'gestion', component: Gestion, canActivate: [adminGuard], title: 'Administrar | SistemaGimnasio' },
  { path: 'operaciones', component: Operaciones, canActivate: [adminGuard], title: 'Operaciones | SistemaGimnasio' },
  { path: 'reportes', component: Reportes, canActivate: [adminGuard], title: 'Reportes | SistemaGimnasio' },
  { path: 'bitacora', component: Bitacora, canActivate: [authGuard], title: 'Bitacora local | SistemaGimnasio' },
  { path: 'entrenamiento', component: Entrenamiento, canActivate: [authGuard], title: 'Entrenamiento | SistemaGimnasio' },
  { path: 'dashboard', component: Dashboard, canActivate: [authGuard], title: 'Panel | SistemaGimnasio' },
  { path: '', pathMatch: 'full', redirectTo: 'dashboard' },
  { path: '**', redirectTo: 'dashboard' }
];
