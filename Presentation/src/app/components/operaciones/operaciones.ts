import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../../shared/services/auth';

type Seccion = 'membresias' | 'pagos' | 'asistencias';
type MetodoPago = 'EFECTIVO' | 'TARJETA' | 'TRANSFERENCIA' | 'SINPE_MOVIL';
interface Pagina<T> {
  success: boolean;
  data: T[];
  pagination: { page: number; limit: number; total: number };
}
interface Respuesta<T> { success: boolean; data: T; message?: string; }
interface Cliente {
  id: number; nombre_completo: string; activo: number; usuario_activo: number;
}
interface Plan {
  id: number; nombre: string; precio: string; duracion_meses: number; activo: number;
}
interface Membresia {
  id: number; cliente_id: number; cliente_nombre: string; plan_nombre: string;
  fecha_inicio: string; fecha_vencimiento: string; estado: string;
  precio_contratado: string; fecha_cancelacion: string | null;
}
interface Pago {
  id: number; membresia_id: number; cliente_nombre: string; plan_nombre: string;
  monto: string; metodo_pago: string; fecha_hora: string; referencia: string | null;
}
interface Asistencia {
  id: number; cliente_id: number; cliente_nombre: string;
  fecha_entrada_local: string; hora_entrada_local: string;
}

@Component({
  selector: 'app-operaciones',
  standalone: true,
  imports: [FormsModule, RouterLink],
  templateUrl: './operaciones.html',
  styleUrl: './operaciones.css'
})
export class Operaciones implements OnInit {
  private readonly http = inject(HttpClient);
  readonly auth = inject(AuthService);
  readonly seccion = signal<Seccion>('membresias');
  readonly registros = signal<(Membresia | Pago | Asistencia)[]>([]);
  readonly clientes = signal<Cliente[]>([]);
  readonly planes = signal<Plan[]>([]);
  readonly pagina = signal(1);
  readonly total = signal(0);
  readonly cargando = signal(false);
  readonly guardando = signal(false);
  readonly error = signal('');
  readonly aviso = signal('');
  readonly errorCatalogos = signal('');
  readonly formulario = signal(false);
  readonly metodos: MetodoPago[] = ['EFECTIVO', 'TARJETA', 'TRANSFERENCIA', 'SINPE_MOVIL'];
  clienteId: number | null = null;
  planId: number | null = null;
  fechaInicio = '';
  metodoPago: MetodoPago = 'EFECTIVO';
  referencia = '';
  private solicitud = 0;

  ngOnInit(): void {
    void this.cargarCatalogos();
    void this.cargar();
  }

  cambiar(seccion: Seccion): void {
    this.seccion.set(seccion);
    this.pagina.set(1);
    this.formulario.set(false);
    this.error.set('');
    this.aviso.set('');
    void this.cargar();
  }

  abrirFormulario(): void {
    this.clienteId = null;
    this.planId = null;
    this.fechaInicio = '';
    this.metodoPago = 'EFECTIVO';
    this.referencia = '';
    this.formulario.set(true);
    this.error.set('');
    this.aviso.set('');
  }

  async cargarCatalogos(): Promise<void> {
    this.errorCatalogos.set('');
    try {
      const [clientes, planes] = await Promise.all([
        this.obtenerCatalogo<Cliente>('clientes'),
        this.obtenerCatalogo<Plan>('planes')
      ]);
      this.clientes.set(clientes.filter(c => Number(c.activo) === 1 && Number(c.usuario_activo) === 1));
      this.planes.set(planes.filter(p => Number(p.activo) === 1));
    } catch (error) {
      this.errorCatalogos.set('No se pudo cargar el catálogo de clientes y planes. ' + this.mensajeError(error));
    }
  }

  private async obtenerCatalogo<T>(recurso: string): Promise<T[]> {
    const todos: T[] = [];
    for (let pagina = 1; pagina <= 20; pagina++) {
      const params = new HttpParams().set('page', pagina).set('limit', 50);
      const resultado = await firstValueFrom(this.http.get<Pagina<T>>(`/api/${recurso}`, { params }));
      todos.push(...(resultado.data ?? []));
      if (todos.length >= resultado.pagination.total) return todos;
      if (!resultado.data?.length) break;
    }
    throw new Error(`El catálogo ${recurso} supera el límite de carga. Utiliza un ID o implementa búsqueda en servidor.`);
  }

  async cargar(): Promise<void> {
    const version = ++this.solicitud;
    const seccion = this.seccion();
    this.cargando.set(true);
    this.error.set('');
    try {
      const params = new HttpParams().set('page', this.pagina()).set('limit', 10);
      const resultado = await firstValueFrom(
        this.http.get<Pagina<Membresia | Pago | Asistencia>>(`/api/${seccion}`, { params })
      );
      if (version !== this.solicitud) return;
      this.registros.set(resultado.data ?? []);
      this.total.set(resultado.pagination?.total ?? 0);
    } catch (error) {
      if (version !== this.solicitud) return;
      this.registros.set([]);
      this.total.set(0);
      this.error.set(this.mensajeError(error));
    } finally {
      if (version === this.solicitud) this.cargando.set(false);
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

  async registrarMembresia(): Promise<void> {
    if (this.guardando()) return;
    this.error.set('');
    if (!this.clienteId || !this.planId || !/^\d{4}-\d{2}-\d{2}$/.test(this.fechaInicio) ||
        !this.metodos.includes(this.metodoPago) || this.referencia.length > 100) {
      this.error.set('Selecciona un cliente, un plan, una fecha válida y un método de pago.');
      return;
    }
    if (!window.confirm('¿Confirmar contratación y registrar el pago completo?')) return;
    this.guardando.set(true);
    try {
      const cuerpo = {
        cliente_id: this.clienteId,
        plan_id: this.planId,
        fecha_inicio: this.fechaInicio,
        metodo_pago: this.metodoPago,
        ...(this.referencia.trim() ? { referencia: this.referencia.trim() } : {})
      };
      const resultado = await firstValueFrom(
        this.http.post<Respuesta<{ membresia: { id: number }; pago: { id: number } }>>('/api/membresias', cuerpo)
      );
      this.formulario.set(false);
      this.aviso.set(`Membresía #${resultado.data.membresia.id} y pago #${resultado.data.pago.id} registrados.`);
      this.seccion.set('membresias');
      this.pagina.set(1);
      await this.cargar();
    } catch (error) {
      this.error.set(this.mensajeError(error));
    } finally {
      this.guardando.set(false);
    }
  }

  async cancelar(item: Membresia): Promise<void> {
    if (this.guardando() || item.estado === 'CANCELADA') return;
    const motivo = window.prompt(`Motivo de cancelación de la membresía #${item.id}:`);
    if (motivo === null) return;
    if (!motivo.trim() || motivo.trim().length > 500) {
      this.error.set('Es obligatorio indicar un motivo de máximo 500 caracteres.');
      return;
    }
    if (!window.confirm('¿Cancelar esta membresía? El pago y las fechas originales se conservarán.')) return;
    this.error.set('');
    this.guardando.set(true);
    try {
      await firstValueFrom(this.http.post(`/api/membresias/${item.id}/cancelar`, {
        motivo_cancelacion: motivo.trim()
      }));
      this.aviso.set(`Membresía #${item.id} cancelada; su pago permanece en el historial.`);
      await this.cargar();
    } catch (error) {
      this.error.set(this.mensajeError(error));
    } finally {
      this.guardando.set(false);
    }
  }

  async registrarAsistencia(): Promise<void> {
    if (this.guardando()) return;
    this.error.set('');
    if (!this.clienteId) {
      this.error.set('Selecciona un cliente activo.');
      return;
    }
    if (!window.confirm('¿Registrar la entrada de este cliente hoy? La fecha y hora las establece el servidor.')) return;
    this.guardando.set(true);
    try {
      const resultado = await firstValueFrom(
        this.http.post<Respuesta<Asistencia>>('/api/asistencias', { cliente_id: this.clienteId })
      );
      this.formulario.set(false);
      this.aviso.set(`Entrada #${resultado.data.id} registrada correctamente.`);
      this.pagina.set(1);
      await this.cargar();
    } catch (error) {
      this.error.set(this.mensajeError(error));
    } finally {
      this.guardando.set(false);
    }
  }

  comoMembresia(fila: Membresia | Pago | Asistencia): Membresia { return fila as Membresia; }
  comoPago(fila: Membresia | Pago | Asistencia): Pago { return fila as Pago; }
  comoAsistencia(fila: Membresia | Pago | Asistencia): Asistencia { return fila as Asistencia; }

  private mensajeError(error: unknown): string {
    if (error instanceof HttpErrorResponse) {
      const texto = error.error?.message;
      if (typeof texto === 'string' && texto.trim()) return texto;
      if (error.status === 401) return 'La sesión expiró. Vuelve a ingresar.';
      if (error.status === 403) return 'No tienes permiso para esta operación.';
      if (error.status === 409) return 'Existe un conflicto de vigencia o un registro duplicado.';
    }
    if (error instanceof Error) return error.message;
    return 'No fue posible completar la operación. Verifica la conexión con Business.';
  }
}
