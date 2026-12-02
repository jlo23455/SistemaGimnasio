import { Component, computed, inject, OnInit, signal } from '@angular/core';
import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../../shared/services/auth';

type Seccion = 'entrenadores' | 'ejercicios' | 'rutinas';
interface Pagina<T> {
  success: boolean;
  data: T[];
  pagination: { page: number; limit: number; total: number };
}
interface Respuesta<T> { success: boolean; data: T; message?: string; }
interface Entrenador {
  id: number; usuario_id: number; gimnasio_id: number; username: string;
  nombre_completo: string; identificacion_personal: string | null;
  telefono: string | null; correo: string | null; especialidad: string | null;
  activo: number; usuario_activo: number;
}
interface Ejercicio {
  id: number; gimnasio_id: number; nombre: string; descripcion: string;
  grupo_muscular: string | null; equipo_requerido: string | null; activo: number;
}
interface Cliente {
  id: number; nombre_completo: string; entrenador_id: number | null;
  activo: number; usuario_activo: number;
}
interface Rutina {
  id: number; cliente_id: number; entrenador_id: number; nombre: string;
  objetivo: string | null; observaciones: string | null; activa: number;
  cliente_nombre: string; entrenador_nombre: string;
}
interface Detalle {
  id: number; rutina_id: number; ejercicio_id: number; ejercicio_nombre: string;
  numero_sesion: number; orden: number;
  series: number | null; repeticiones: number | null;
  carga_kg: string | null; duracion_segundos: number | null;
  descanso_segundos: number | null; observaciones: string | null;
}
interface EntrenadorForm {
  username: string; password: string; nombre_completo: string;
  identificacion_personal: string; telefono: string; correo: string; especialidad: string;
}
interface EjercicioForm {
  nombre: string; descripcion: string; grupo_muscular: string; equipo_requerido: string;
}
interface RutinaForm { cliente_id: number; nombre: string; objetivo: string; observaciones: string; }
interface DetalleForm {
  ejercicio_id: number; numero_sesion: number; orden: number;
  series: number | null; repeticiones: number | null; carga_kg: string;
  duracion_segundos: number | null; descanso_segundos: number | null; observaciones: string;
}
const nuevoEntrenador = (): EntrenadorForm => ({
  username: '', password: '', nombre_completo: '', identificacion_personal: '',
  telefono: '', correo: '', especialidad: ''
});
const nuevoEjercicio = (): EjercicioForm => ({ nombre: '', descripcion: '', grupo_muscular: '', equipo_requerido: '' });
const nuevaRutina = (): RutinaForm => ({ cliente_id: 0, nombre: '', objetivo: '', observaciones: '' });
const nuevoDetalle = (): DetalleForm => ({
  ejercicio_id: 0, numero_sesion: 1, orden: 1, series: 3, repeticiones: 10,
  carga_kg: '', duracion_segundos: null, descanso_segundos: 60, observaciones: ''
});

@Component({
  selector: 'app-entrenamiento',
  imports: [FormsModule, RouterLink],
  templateUrl: './entrenamiento.html',
  styleUrl: './entrenamiento.css'
})
export class Entrenamiento implements OnInit {
  private readonly http = inject(HttpClient);
  readonly auth = inject(AuthService);
  readonly rol = computed(() => this.auth.usuario()?.rol_id ?? 0);
  readonly administra = computed(() => this.rol() === 1);
  readonly puedeEditar = computed(() => this.rol() === 1 || this.rol() === 2);
  readonly seccion = signal<Seccion>('rutinas');
  readonly entrenadores = signal<Entrenador[]>([]);
  readonly ejercicios = signal<Ejercicio[]>([]);
  readonly rutinas = signal<Rutina[]>([]);
  readonly clientes = signal<Cliente[]>([]);
  readonly ejerciciosActivos = signal<Ejercicio[]>([]);
  readonly pagina = signal(1);
  readonly total = signal(0);
  readonly cargando = signal(false);
  readonly guardando = signal(false);
  readonly error = signal('');
  readonly aviso = signal('');
  readonly formularioVisible = signal(false);
  readonly editandoId = signal<number | null>(null);
  readonly rutinaAbierta = signal<Rutina | null>(null);
  readonly detalles = signal<Detalle[]>([]);
  readonly cargandoDetalles = signal(false);
  readonly detalleVisible = signal(false);
  readonly detalleEditandoId = signal<number | null>(null);
  readonly titulo = computed(() => ({
    entrenadores: 'Entrenadores', ejercicios: 'Ejercicios', rutinas: 'Rutinas'
  })[this.seccion()]);
  filtro = '';
  entrenador: EntrenadorForm = nuevoEntrenador();
  ejercicio: EjercicioForm = nuevoEjercicio();
  rutina: RutinaForm = nuevaRutina();
  detalle: DetalleForm = nuevoDetalle();

  ngOnInit(): void {
    this.seccion.set(this.administra() ? 'entrenadores' : this.rol() === 2 ? 'ejercicios' : 'rutinas');
    void this.cargar();
    if (this.puedeEditar()) void this.cargarCatalogos();
  }

  cambiar(seccion: Seccion): void {
    if (seccion === 'entrenadores' && !this.administra()) return;
    if (seccion === 'ejercicios' && !this.puedeEditar()) return;
    this.seccion.set(seccion);
    this.pagina.set(1);
    this.filtro = '';
    this.error.set(''); this.aviso.set('');
    this.cerrarFormulario(); this.cerrarDetalles();
    void this.cargar();
  }

  async cargar(): Promise<void> {
    const actual = this.seccion();
    this.cargando.set(true); this.error.set('');
    let params = new HttpParams().set('page', this.pagina()).set('limit', 10);
    if (this.filtro.trim() && actual !== 'rutinas') params = params.set('nombre', this.filtro.trim());
    try {
      if (actual === 'entrenadores') {
        const r = await firstValueFrom(this.http.get<Pagina<Entrenador>>('/api/entrenadores', { params }));
        if (this.seccion() !== actual) return;
        this.entrenadores.set(r.data ?? []); this.total.set(r.pagination?.total ?? 0);
      } else if (actual === 'ejercicios') {
        const r = await firstValueFrom(this.http.get<Pagina<Ejercicio>>('/api/ejercicios', { params }));
        if (this.seccion() !== actual) return;
        this.ejercicios.set(r.data ?? []); this.total.set(r.pagination?.total ?? 0);
      } else {
        const r = await firstValueFrom(this.http.get<Pagina<Rutina>>('/api/rutinas', { params }));
        if (this.seccion() !== actual) return;
        this.rutinas.set(r.data ?? []); this.total.set(r.pagination?.total ?? 0);
      }
    } catch (e) {
      if (this.seccion() === actual) this.error.set(this.mensaje(e));
    } finally {
      if (this.seccion() === actual) this.cargando.set(false);
    }
  }

  async cargarCatalogos(): Promise<void> {
    try {
      const [clientes, ejercicios] = await Promise.all([
        this.obtenerTodos<Cliente>('clientes'), this.obtenerTodos<Ejercicio>('ejercicios')
      ]);
      this.clientes.set(clientes.filter(c => Number(c.activo) === 1 && Number(c.usuario_activo) === 1));
      this.ejerciciosActivos.set(ejercicios.filter(e => Number(e.activo) === 1));
    } catch (e) {
      this.error.set('No se pudieron cargar los catálogos de clientes y ejercicios. ' + this.mensaje(e));
    }
  }

  private async obtenerTodos<T>(recurso: string): Promise<T[]> {
    const lista: T[] = [];
    for (let page = 1; page <= 50; page++) {
      const params = new HttpParams().set('page', page).set('limit', 50);
      const r = await firstValueFrom(this.http.get<Pagina<T>>(`/api/${recurso}`, { params }));
      lista.push(...(r.data ?? []));
      if (lista.length >= (r.pagination?.total ?? 0)) return lista;
      if (!r.data?.length) return lista;
    }
    throw new Error(`La lista de ${recurso} excede el máximo de consulta.`);
  }

  buscar(): void { this.pagina.set(1); void this.cargar(); }
  anterior(): void { if (this.pagina() > 1) { this.pagina.update(v => v - 1); void this.cargar(); } }
  siguiente(): void {
    if (this.pagina() * 10 < this.total()) { this.pagina.update(v => v + 1); void this.cargar(); }
  }

  nuevo(): void {
    if (!this.puedeEditar() || (this.seccion() === 'entrenadores' && !this.administra())) return;
    this.editandoId.set(null);
    this.entrenador = nuevoEntrenador(); this.ejercicio = nuevoEjercicio(); this.rutina = nuevaRutina();
    this.formularioVisible.set(true); this.error.set(''); this.aviso.set('');
    if (this.seccion() === 'rutinas') void this.cargarCatalogos();
  }
  editarEntrenador(item: Entrenador): void {
    if (!this.administra()) return;
    this.editandoId.set(item.id);
    this.entrenador = {
      username: item.username, password: '', nombre_completo: item.nombre_completo,
      identificacion_personal: item.identificacion_personal ?? '',
      telefono: item.telefono ?? '', correo: item.correo ?? '', especialidad: item.especialidad ?? ''
    };
    this.formularioVisible.set(true); this.error.set(''); this.aviso.set('');
  }
  editarEjercicio(item: Ejercicio): void {
    if (!this.puedeEditar()) return;
    this.editandoId.set(item.id);
    this.ejercicio = {
      nombre: item.nombre, descripcion: item.descripcion,
      grupo_muscular: item.grupo_muscular ?? '', equipo_requerido: item.equipo_requerido ?? ''
    };
    this.formularioVisible.set(true); this.error.set(''); this.aviso.set('');
  }
  editarRutina(item: Rutina): void {
    if (!this.puedeEditar()) return;
    this.editandoId.set(item.id);
    this.rutina = { cliente_id: item.cliente_id, nombre: item.nombre,
      objetivo: item.objetivo ?? '', observaciones: item.observaciones ?? '' };
    this.formularioVisible.set(true); this.error.set(''); this.aviso.set('');
  }
  cerrarFormulario(): void { this.formularioVisible.set(false); this.editandoId.set(null); }

  async guardarEntrenador(): Promise<void> {
    if (!this.administra() || this.guardando()) return;
    const id = this.editandoId();
    const e = this.entrenador;
    if (!e.nombre_completo.trim() || e.nombre_completo.length > 150 ||
      (id === null && (!e.username.trim() || e.username.length > 50 || e.password.length < 8 || e.password.length > 72)) ||
      (id !== null && e.password !== '' && (e.password.length < 8 || e.password.length > 72)) ||
      e.especialidad.length > 150 || e.telefono.length > 25 || e.identificacion_personal.length > 30 ||
      e.correo.length > 254 || (!!e.correo && !/^\S+@\S+\.\S+$/.test(e.correo))) {
      this.error.set('Revisa los campos del entrenador, el correo y la contraseña (8–72 caracteres).'); return;
    }
    const body: Record<string, unknown> = {
      nombre_completo: e.nombre_completo.trim(),
      identificacion_personal: e.identificacion_personal.trim() || null,
      telefono: e.telefono.trim() || null,
      correo: e.correo.trim() || null,
      especialidad: e.especialidad.trim() || null
    };
    if (id === null) { body['username'] = e.username.trim(); body['password'] = e.password; body['activo'] = 1; }
    else if (e.password) body['password'] = e.password;
    await this.guardar('entrenadores', body, id);
  }

  async guardarEjercicio(): Promise<void> {
    if (!this.puedeEditar() || this.guardando()) return;
    const id = this.editandoId(); const e = this.ejercicio;
    if (!e.nombre.trim() || e.nombre.length > 150 || !e.descripcion.trim() ||
      e.descripcion.length > 2000 || e.grupo_muscular.length > 100 || e.equipo_requerido.length > 150) {
      this.error.set('Nombre y descripción son obligatorios. Comprueba sus longitudes.'); return;
    }
    const body: Record<string, unknown> = {
      nombre: e.nombre.trim(), descripcion: e.descripcion.trim(),
      grupo_muscular: e.grupo_muscular.trim() || null, equipo_requerido: e.equipo_requerido.trim() || null
    };
    if (id === null) body['activo'] = 1;
    await this.guardar('ejercicios', body, id);
  }

  async guardarRutina(): Promise<void> {
    if (!this.puedeEditar() || this.guardando()) return;
    const id = this.editandoId(); const r = this.rutina;
    if (!r.nombre.trim() || r.nombre.length > 150 || r.objetivo.length > 500 ||
      r.observaciones.length > 2000 || (id === null && (!Number.isInteger(Number(r.cliente_id)) || Number(r.cliente_id) < 1))) {
      this.error.set('Indica el cliente y un nombre válido para la rutina.'); return;
    }
    const body: Record<string, unknown> = {
      nombre: r.nombre.trim(), objetivo: r.objetivo.trim() || null,
      observaciones: r.observaciones.trim() || null
    };
    if (id === null) { body['cliente_id'] = Number(r.cliente_id); body['activa'] = 0; }
    await this.guardar('rutinas', body, id);
  }

  private async guardar(recurso: Seccion, body: Record<string, unknown>, id: number | null): Promise<void> {
    if (!window.confirm(id === null ? '¿Crear este registro?' : '¿Guardar los cambios?')) return;
    this.error.set(''); this.guardando.set(true);
    try {
      if (id === null) await firstValueFrom(this.http.post(`/api/${recurso}`, body));
      else await firstValueFrom(this.http.put(`/api/${recurso}/${id}`, body));
      this.cerrarFormulario(); this.aviso.set(id === null ? 'Registro creado correctamente.' : 'Cambios guardados.');
      await this.cargar();
      if (recurso === 'ejercicios') await this.cargarCatalogos();
    } catch (e) { this.error.set(this.mensaje(e)); }
    finally { this.guardando.set(false); }
  }

  async desactivar(recurso: Seccion, id: number, nombre: string): Promise<void> {
    if (!this.puedeEditar() || (recurso === 'entrenadores' && !this.administra()) || this.guardando()) return;
    const texto = recurso === 'rutinas' ? 'Desactivar la rutina sin borrar su historial' :
      recurso === 'entrenadores' ? 'Desactivar al entrenador (no debe tener clientes activos)' :
      'Desactivar el ejercicio';
    if (!window.confirm(`${texto}: ${nombre}?`)) return;
    this.error.set(''); this.guardando.set(true);
    try {
      await firstValueFrom(this.http.delete(`/api/${recurso}/${id}`));
      this.aviso.set('Registro desactivado.');
      if (recurso === 'ejercicios') await this.cargarCatalogos();
      await this.cargar();
    } catch (e) { this.error.set(this.mensaje(e)); }
    finally { this.guardando.set(false); }
  }

  async activar(r: Rutina): Promise<void> {
    if (!this.puedeEditar() || this.guardando()) return;
    if (!window.confirm(`¿Activar «${r.nombre}» para ${r.cliente_nombre}? Si ya tiene una rutina activa, la reemplazará.`)) return;
    this.error.set(''); this.guardando.set(true);
    try {
      await firstValueFrom(this.http.post(`/api/rutinas/${r.id}/activar`, {}));
      this.aviso.set('Rutina activada correctamente.'); await this.cargar();
    } catch (e) { this.error.set(this.mensaje(e)); }
    finally { this.guardando.set(false); }
  }

  async abrirDetalles(r: Rutina): Promise<void> {
    this.rutinaAbierta.set(r); this.detalleVisible.set(false); this.detalleEditandoId.set(null);
    await this.cargarDetalles(r.id);
    if (this.puedeEditar()) void this.cargarCatalogos();
  }
  cerrarDetalles(): void { this.rutinaAbierta.set(null); this.detalles.set([]); this.detalleVisible.set(false); }
  private async cargarDetalles(id: number): Promise<void> {
    this.error.set(''); this.cargandoDetalles.set(true);
    try {
      const r = await firstValueFrom(this.http.get<Respuesta<Detalle[]>>(`/api/rutinas/${id}/detalles`));
      if (this.rutinaAbierta()?.id === id) this.detalles.set(r.data ?? []);
    } catch (e) { this.error.set(this.mensaje(e)); }
    finally { this.cargandoDetalles.set(false); }
  }
  nuevoDetalle(): void {
    if (!this.puedeEditar() || !this.rutinaAbierta()) return;
    const ultimo = this.detalles().reduce((max, d) => Math.max(max, Number(d.orden)), 0);
    this.detalle = { ...nuevoDetalle(), orden: ultimo + 1 };
    this.detalleEditandoId.set(null); this.detalleVisible.set(true); this.error.set('');
  }
  editarDetalle(d: Detalle): void {
    if (!this.puedeEditar()) return;
    this.detalle = {
      ejercicio_id: d.ejercicio_id, numero_sesion: d.numero_sesion, orden: d.orden,
      series: d.series, repeticiones: d.repeticiones, carga_kg: d.carga_kg ?? '',
      duracion_segundos: d.duracion_segundos, descanso_segundos: d.descanso_segundos,
      observaciones: d.observaciones ?? ''
    };
    this.detalleEditandoId.set(d.id); this.detalleVisible.set(true); this.error.set('');
  }
  async guardarDetalle(): Promise<void> {
    if (!this.puedeEditar() || this.guardando()) return;
    const rutina = this.rutinaAbierta(); if (!rutina) return;
    const d = this.detalle;
    if (![d.ejercicio_id,d.numero_sesion,d.orden].every(v => Number.isInteger(Number(v)) && Number(v) > 0) ||
      (d.series != null && (!Number.isInteger(Number(d.series)) || Number(d.series) < 1)) ||
      (d.repeticiones != null && (!Number.isInteger(Number(d.repeticiones)) || Number(d.repeticiones) < 1)) ||
      (d.carga_kg !== '' && (!/^\d{1,5}(?:\.\d{1,2})?$/.test(String(d.carga_kg)))) ||
      (d.descanso_segundos != null && Number(d.descanso_segundos) < 0) ||
      (d.duracion_segundos != null && Number(d.duracion_segundos) < 0) || d.observaciones.length > 1000) {
      this.error.set('Revisa ejercicio, sesión, orden, series, repeticiones, carga y tiempos.'); return;
    }
    const body = {
      ejercicio_id: Number(d.ejercicio_id), numero_sesion: Number(d.numero_sesion), orden: Number(d.orden),
      series: d.series === null ? null : Number(d.series),
      repeticiones: d.repeticiones === null ? null : Number(d.repeticiones),
      carga_kg: d.carga_kg === '' ? null : String(d.carga_kg),
      duracion_segundos: d.duracion_segundos === null ? null : Number(d.duracion_segundos),
      descanso_segundos: d.descanso_segundos === null ? null : Number(d.descanso_segundos),
      observaciones: d.observaciones.trim() || null
    };
    const id = this.detalleEditandoId();
    if (!window.confirm(id === null ? '¿Agregar ejercicio a esta rutina?' : '¿Guardar cambios del ejercicio asignado?')) return;
    this.error.set(''); this.guardando.set(true);
    try {
      const uri = `/api/rutinas/${rutina.id}/detalles`;
      if (id === null) await firstValueFrom(this.http.post(uri, body));
      else await firstValueFrom(this.http.put(`${uri}/${id}`, body));
      this.detalleVisible.set(false); this.detalleEditandoId.set(null);
      this.aviso.set('Detalles de la rutina actualizados.');
      await this.cargarDetalles(rutina.id);
    } catch (e) { this.error.set(this.mensaje(e)); }
    finally { this.guardando.set(false); }
  }
  async quitarDetalle(d: Detalle): Promise<void> {
    const rutina = this.rutinaAbierta();
    if (!this.puedeEditar() || this.guardando() || !rutina || !window.confirm(`¿Eliminar «${d.ejercicio_nombre}» de esta rutina?`)) return;
    this.error.set(''); this.guardando.set(true);
    try {
      await firstValueFrom(this.http.delete(`/api/rutinas/${rutina.id}/detalles/${d.id}`));
      this.aviso.set('Ejercicio retirado de la rutina.'); await this.cargarDetalles(rutina.id);
    } catch (e) { this.error.set(this.mensaje(e)); }
    finally { this.guardando.set(false); }
  }
  private mensaje(error: unknown): string {
    if (error instanceof HttpErrorResponse) {
      const msg = error.error?.message;
      if (typeof msg === 'string' && msg.trim()) return msg;
      if (error.status === 401) return 'Sesión expirada. Inicia sesión nuevamente.';
      if (error.status === 403) return 'No tienes permiso para realizar esta acción.';
      if (error.status === 404) return 'Registro no encontrado o fuera de tu gimnasio.';
      if (error.status === 409) return 'Hay un conflicto con los registros relacionados.';
      return `Error HTTP ${error.status}. Revisa Business.`;
    }
    return error instanceof Error ? error.message : 'No se pudo completar la operación.';
  }
}
