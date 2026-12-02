import { Component, inject, OnInit, signal } from '@angular/core';
import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../../shared/services/auth';

type Seccion = 'planes' | 'clientes';
interface RespuestaPagina<T> {
  success: boolean;
  data: T[];
  pagination: { page: number; limit: number; total: number };
}
interface Respuesta<T> { success: boolean; data: T; message?: string; }
interface Plan {
  id: number; gimnasio_id: number; nombre: string; descripcion: string;
  precio: string; duracion_meses: number; activo: number;
}
interface Cliente {
  id: number; usuario_id: number; gimnasio_id: number; username: string;
  nombre_completo: string; identificacion_personal: string;
  telefono: string | null; correo: string | null;
  fecha_nacimiento: string | null; entrenador_id: number | null;
  activo: number; usuario_activo: number;
}
interface PlanFormulario {
  nombre: string; descripcion: string; precio: string;
  duracion_meses: number; activo: number;
}
interface ClienteFormulario {
  username: string; password: string; nombre_completo: string;
  identificacion_personal: string; telefono: string; correo: string;
  fecha_nacimiento: string; entrenador_id: string; activo: number;
}

const PLAN_VACIO = (): PlanFormulario => ({
  nombre: '', descripcion: '', precio: '', duracion_meses: 1, activo: 1
});
const CLIENTE_VACIO = (): ClienteFormulario => ({
  username: '', password: '', nombre_completo: '', identificacion_personal: '',
  telefono: '', correo: '', fecha_nacimiento: '', entrenador_id: '', activo: 1
});

@Component({
  selector: 'app-gestion',
  imports: [FormsModule, RouterLink],
  templateUrl: './gestion.html',
  styleUrl: './gestion.css'
})
export class Gestion implements OnInit {
  private readonly http = inject(HttpClient);
  readonly auth = inject(AuthService);
  readonly seccion = signal<Seccion>('planes');
  readonly planes = signal<Plan[]>([]);
  readonly clientes = signal<Cliente[]>([]);
  readonly pagina = signal(1);
  readonly total = signal(0);
  readonly cargando = signal(false);
  readonly guardando = signal(false);
  readonly error = signal('');
  readonly aviso = signal('');
  readonly editandoId = signal<number | null>(null);
  readonly formularioVisible = signal(false);
  filtro = '';
  plan: PlanFormulario = PLAN_VACIO();
  cliente: ClienteFormulario = CLIENTE_VACIO();

  ngOnInit(): void { void this.cargar(); }

  cambiar(seccion: Seccion): void {
    this.seccion.set(seccion);
    this.pagina.set(1);
    this.filtro = '';
    this.cerrarFormulario();
    void this.cargar();
  }

  nuevaEntrada(): void {
    this.editandoId.set(null);
    this.plan = PLAN_VACIO();
    this.cliente = CLIENTE_VACIO();
    this.error.set('');
    this.aviso.set('');
    this.formularioVisible.set(true);
  }

  editarPlan(item: Plan): void {
    this.seccion.set('planes');
    this.editandoId.set(item.id);
    this.plan = {
      nombre: item.nombre,
      descripcion: item.descripcion,
      precio: item.precio,
      duracion_meses: item.duracion_meses,
      activo: item.activo
    };
    this.error.set('');
    this.aviso.set('');
    this.formularioVisible.set(true);
  }

  editarCliente(item: Cliente): void {
    this.seccion.set('clientes');
    this.editandoId.set(item.id);
    this.cliente = {
      username: item.username,
      password: '',
      nombre_completo: item.nombre_completo,
      identificacion_personal: item.identificacion_personal,
      telefono: item.telefono ?? '',
      correo: item.correo ?? '',
      fecha_nacimiento: item.fecha_nacimiento ?? '',
      entrenador_id: item.entrenador_id == null ? '' : String(item.entrenador_id),
      activo: item.activo
    };
    this.error.set('');
    this.aviso.set('');
    this.formularioVisible.set(true);
  }

  cerrarFormulario(): void {
    this.formularioVisible.set(false);
    this.editandoId.set(null);
  }

  buscar(): void {
    this.pagina.set(1);
    void this.cargar();
  }

  async cargar(): Promise<void> {
    const seccion = this.seccion();
    this.cargando.set(true);
    this.error.set('');
    let params = new HttpParams()
      .set('page', this.pagina())
      .set('limit', 10);
    if (this.filtro.trim()) params = params.set('nombre', this.filtro.trim());
    try {
      if (seccion === 'planes') {
        const resultado = await firstValueFrom(
          this.http.get<RespuestaPagina<Plan>>('/api/planes', { params })
        );
        if (this.seccion() !== seccion) return;
        this.planes.set(resultado.data ?? []);
        this.total.set(resultado.pagination?.total ?? 0);
      } else {
        const resultado = await firstValueFrom(
          this.http.get<RespuestaPagina<Cliente>>('/api/clientes', { params })
        );
        if (this.seccion() !== seccion) return;
        this.clientes.set(resultado.data ?? []);
        this.total.set(resultado.pagination?.total ?? 0);
      }
    } catch (e) {
      if (this.seccion() === seccion) this.error.set(this.mensajeError(e));
    } finally {
      if (this.seccion() === seccion) this.cargando.set(false);
    }
  }

  anterior(): void {
    if (this.pagina() > 1) {
      this.pagina.update(n => n - 1);
      void this.cargar();
    }
  }

  siguiente(): void {
    if (this.pagina() * 10 < this.total()) {
      this.pagina.update(n => n + 1);
      void this.cargar();
    }
  }

  private mensajeError(error: unknown): string {
    if (error instanceof HttpErrorResponse) {
      const texto = error.error?.message;
      if (typeof texto === 'string' && texto.trim()) return texto;
      if (error.status === 401) return 'La sesión expiró. Vuelve a iniciar sesión.';
      if (error.status === 403) return 'No tienes permiso para esta operación.';
      if (error.status === 409) return 'Existe un registro incompatible o duplicado.';
    }
    return 'No fue posible completar la operación. Revisa Business.';
  }

  async guardarPlan(): Promise<void> {
    if (this.guardando()) return;
    this.error.set('');
    const datos = {
      nombre: this.plan.nombre.trim(),
      descripcion: this.plan.descripcion.trim(),
      precio: String(this.plan.precio).trim(),
      duracion_meses: Number(this.plan.duracion_meses),
      activo: Number(this.plan.activo)
    };
    if (!datos.nombre || datos.nombre.length > 100 ||
        !datos.descripcion || datos.descripcion.length > 1000 ||
        !/^\d{1,10}(?:\.\d{1,2})?$/.test(datos.precio) || Number(datos.precio) <= 0 ||
        !Number.isInteger(datos.duracion_meses) || datos.duracion_meses < 1 ||
        datos.duracion_meses > 65535) {
      this.error.set('Revisa nombre, descripción, precio y duración.');
      return;
    }
    const id = this.editandoId();
    if (!window.confirm(id === null ? '¿Crear este plan?' : '¿Guardar cambios del plan?')) return;
    this.guardando.set(true);
    try {
      if (id === null) {
        await firstValueFrom(this.http.post<Respuesta<Plan>>('/api/planes', datos));
      } else {
        await firstValueFrom(this.http.put<Respuesta<Plan>>(`/api/planes/${id}`, datos));
      }
      this.cerrarFormulario();
      this.aviso.set(id === null ? 'Plan creado correctamente.' : 'Plan actualizado correctamente.');
      await this.cargar();
    } catch (error) {
      this.error.set(this.mensajeError(error));
    } finally {
      this.guardando.set(false);
    }
  }

  async guardarCliente(): Promise<void> {
    if (this.guardando()) return;
    this.error.set('');
    const id = this.editandoId();
    const entrenadorTexto = this.cliente.entrenador_id.trim();
    const entrenador = entrenadorTexto ? Number(entrenadorTexto) : null;
    if (!this.cliente.username.trim() || this.cliente.username.trim().length > 50 ||
        !this.cliente.nombre_completo.trim() || this.cliente.nombre_completo.trim().length > 150 ||
        !this.cliente.identificacion_personal.trim() || this.cliente.identificacion_personal.trim().length > 30 ||
        (id === null && (this.cliente.password.length < 8 || this.cliente.password.length > 72)) ||
        (id !== null && this.cliente.password !== '' && (this.cliente.password.length < 8 || this.cliente.password.length > 72)) ||
        (entrenador !== null && (!Number.isInteger(entrenador) || entrenador < 1)) ||
        this.cliente.telefono.length > 25 || this.cliente.correo.length > 254 ||
        (this.cliente.correo !== '' && !/^\S+@\S+\.\S+$/.test(this.cliente.correo))) {
      this.error.set('Revisa los campos obligatorios, contraseña (mínimo 8 caracteres) y entrenador.');
      return;
    }
    const datos: Record<string, unknown> = {
      nombre_completo: this.cliente.nombre_completo.trim(),
      identificacion_personal: this.cliente.identificacion_personal.trim(),
      telefono: this.cliente.telefono.trim() || null,
      correo: this.cliente.correo.trim() || null,
      fecha_nacimiento: this.cliente.fecha_nacimiento || null,
      entrenador_id: entrenador,
      activo: Number(this.cliente.activo)
    };
    if (id === null) datos['username'] = this.cliente.username.trim();
    if (this.cliente.password) datos['password'] = this.cliente.password;
    if (!window.confirm(id === null ? '¿Registrar este cliente?' : '¿Guardar cambios del cliente?')) return;
    this.guardando.set(true);
    try {
      if (id === null) {
        await firstValueFrom(this.http.post<Respuesta<Cliente>>('/api/clientes', datos));
      } else {
        await firstValueFrom(this.http.put<Respuesta<Cliente>>(`/api/clientes/${id}`, datos));
      }
      this.cliente.password = '';
      this.cerrarFormulario();
      this.aviso.set(id === null ? 'Cliente registrado correctamente.' : 'Cliente actualizado correctamente.');
      await this.cargar();
    } catch (error) {
      this.error.set(this.mensajeError(error));
    } finally {
      this.guardando.set(false);
    }
  }

  async desactivar(id: number, nombre: string): Promise<void> {
    if (this.guardando()) return;
    if (!window.confirm(`¿Desactivar «${nombre}»? El historial se conservará.`)) return;
    this.error.set('');
    this.guardando.set(true);
    try {
      await firstValueFrom(this.http.delete<Respuesta<unknown>>(`/api/${this.seccion()}/${id}`));
      this.aviso.set('Registro desactivado; historial conservado.');
      await this.cargar();
    } catch (error) {
      this.error.set(this.mensajeError(error));
    } finally {
      this.guardando.set(false);
    }
  }
}
