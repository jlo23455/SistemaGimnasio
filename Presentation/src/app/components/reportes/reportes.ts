import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpClient, HttpParams } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../../shared/services/auth';

type TipoReporte = 'vencimientos' | 'pagos' | 'asistencias' | 'contrataciones';
interface RespuestaPagina<T> {
  data: T[];
  pagination: { total: number; page: number; limit: number };
}
interface Membresia {
  id: number; cliente_id: number; cliente_nombre: string; plan_id: number; plan_nombre: string;
  fecha_inicio: string; fecha_vencimiento: string; estado: string; precio_contratado: string;
}
interface Pago {
  id: number; cliente_id: number; cliente_nombre: string; plan_id: number; plan_nombre: string;
  metodo_pago: string; monto: string; fecha_hora: string;
}
interface Asistencia {
  id: number; cliente_id: number; cliente_nombre: string; fecha_entrada_local: string;
}
interface Grupo { etiqueta: string; cantidad: number; porcentaje: number; }
interface Fila { id: number; persona: string; concepto: string; fecha: string; valor: string; }
interface Resultado {
  cantidad: number;
  indicador: string;
  indicadorValor: string;
  grupos: Grupo[];
  filas: Fila[];
}

@Component({
  selector: 'app-reportes',
  standalone: true,
  imports: [RouterLink, FormsModule],
  templateUrl: './reportes.html',
  styleUrl: './reportes.css'
})
export class Reportes implements OnInit {
  private readonly http = inject(HttpClient);
  readonly auth = inject(AuthService);
  readonly tipo = signal<TipoReporte>('vencimientos');
  readonly cargando = signal(false);
  readonly error = signal('');
  readonly cargado = signal(false);
  readonly filtrosVersion = signal(0);
  readonly membresias = signal<Membresia[]>([]);
  readonly pagos = signal<Pago[]>([]);
  readonly asistencias = signal<Asistencia[]>([]);
  readonly tipos: { id: TipoReporte; nombre: string; descripcion: string }[] = [
    { id: 'vencimientos', nombre: 'Membresías y vencimientos', descripcion: 'Contratos, estados registrados y fechas de vencimiento' },
    { id: 'pagos', nombre: 'Pagos', descripcion: 'Montos registrados, métodos y fechas de pago' },
    { id: 'asistencias', nombre: 'Asistencias', descripcion: 'Entradas por fecha local y clientes distintos' },
    { id: 'contrataciones', nombre: 'Contrataciones por plan', descripcion: 'Cantidad de membresías contratadas por plan' }
  ];
  desde = '';
  hasta = '';
  plan = '';
  estado = '';
  metodo = '';
  cliente = '';

  readonly seleccion = computed(() => this.tipos.find(t => t.id === this.tipo())!);
  readonly planes = computed(() => {
    const mapa = new Map<number, string>();
    for (const m of this.membresias()) mapa.set(Number(m.plan_id), m.plan_nombre);
    for (const p of this.pagos()) mapa.set(Number(p.plan_id), p.plan_nombre);
    return [...mapa].sort((a, b) => a[0] - b[0]);
  });

  readonly resumen = computed<Resultado>(() => {
    this.filtrosVersion();
    const tipo = this.tipo();
    const fechaAceptada = (fecha: string) => (!this.desde || fecha >= this.desde) && (!this.hasta || fecha <= this.hasta);
    const filtrarPlan = (id: number) => !this.plan || Number(this.plan) === Number(id);
    const filtrarCliente = (id: number) => !this.cliente || Number(this.cliente) === Number(id);
    const filas: Fila[] = [];
    const grupos = new Map<string, number>();
    let valor = 0;
    let indicador = '';
    let indicadorValor = '';
    const sumarGrupo = (grupo: string) => grupos.set(grupo, (grupos.get(grupo) ?? 0) + 1);
    const dinero = (importe: number) => new Intl.NumberFormat('es-CR', { style: 'currency', currency: 'CRC', maximumFractionDigits: 2 }).format(importe);

    if (tipo === 'vencimientos' || tipo === 'contrataciones') {
      const filtradas = this.membresias().filter(m =>
        fechaAceptada(tipo === 'vencimientos' ? m.fecha_vencimiento : m.fecha_inicio) &&
        filtrarPlan(m.plan_id) && filtrarCliente(m.cliente_id) &&
        (!this.estado || m.estado === this.estado)
      );
      for (const m of filtradas) {
        const grupo = tipo === 'vencimientos' ? m.estado : m.plan_nombre;
        sumarGrupo(grupo);
        valor += Number(m.precio_contratado);
        filas.push({
          id: m.id, persona: m.cliente_nombre, concepto: grupo,
          fecha: tipo === 'vencimientos' ? m.fecha_vencimiento : m.fecha_inicio,
          valor: dinero(Number(m.precio_contratado))
        });
      }
      indicador = 'Valor histórico contratado';
      indicadorValor = dinero(valor);
    } else if (tipo === 'pagos') {
      const filtradas = this.pagos().filter(p =>
        fechaAceptada(p.fecha_hora.slice(0, 10)) && filtrarPlan(p.plan_id) &&
        filtrarCliente(p.cliente_id) && (!this.metodo || p.metodo_pago === this.metodo)
      );
      for (const p of filtradas) {
        sumarGrupo(p.metodo_pago);
        valor += Number(p.monto);
        filas.push({ id: p.id, persona: p.cliente_nombre, concepto: p.metodo_pago + ' · ' + p.plan_nombre,
          fecha: p.fecha_hora, valor: dinero(Number(p.monto)) });
      }
      indicador = 'Pagos registrados (no utilidad)';
      indicadorValor = dinero(valor);
    } else {
      const filtradas = this.asistencias().filter(a =>
        fechaAceptada(a.fecha_entrada_local) && filtrarCliente(a.cliente_id)
      );
      const distintos = new Set<number>();
      for (const a of filtradas) {
        sumarGrupo(a.fecha_entrada_local);
        distintos.add(Number(a.cliente_id));
        filas.push({ id: a.id, persona: a.cliente_nombre, concepto: 'Entrada', fecha: a.fecha_entrada_local, valor: '1' });
      }
      indicador = 'Clientes distintos';
      indicadorValor = String(distintos.size);
    }

    const orden = [...grupos.entries()].sort((a, b) => b[1] - a[1]);
    const max = Math.max(1, ...orden.map(x => x[1]));
    return {
      cantidad: filas.length, indicador, indicadorValor, filas,
      grupos: orden.slice(0, 20).map(([etiqueta, cantidad]) => ({ etiqueta, cantidad, porcentaje: Math.round(cantidad * 100 / max) }))
    };
  });

  ngOnInit(): void { void this.cargar(); }

  seleccionar(tipo: TipoReporte): void {
    this.tipo.set(tipo);
    this.desde = '';
    this.hasta = '';
    this.plan = '';
    this.estado = '';
    this.metodo = '';
    this.cliente = '';
  }

  recalcular(): void { this.filtrosVersion.update(n => n + 1); }

  async cargar(): Promise<void> {
    if (this.cargando()) return;
    this.cargando.set(true);
    this.error.set('');
    try {
      const [membresias, pagos, asistencias] = await Promise.all([
        this.obtenerTodo<Membresia>('membresias'),
        this.obtenerTodo<Pago>('pagos'),
        this.obtenerTodo<Asistencia>('asistencias')
      ]);
      this.membresias.set(membresias);
      this.pagos.set(pagos);
      this.asistencias.set(asistencias);
      this.cargado.set(true);
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Error al consultar los datos.');
    } finally {
      this.cargando.set(false);
    }
  }

  private async obtenerTodo<T>(recurso: string): Promise<T[]> {
    const lista: T[] = [];
    for (let pagina = 1; pagina <= 100; pagina++) {
      const params = new HttpParams().set('page', pagina).set('limit', 50);
      const resultado = await firstValueFrom(
        this.http.get<RespuestaPagina<T>>(`/api/${recurso}`, { params })
      );
      lista.push(...(resultado.data ?? []));
      if (lista.length >= resultado.pagination.total) return lista;
      if (!resultado.data?.length) break;
    }
    throw new Error(`El reporte de ${recurso} supera el límite de 100 páginas. Hace falta un endpoint de agregación en Business.`);
  }

  exportarCSV(): void {
    const filas = this.resumen().filas;
    const celda = (valor: string | number) => {
      let texto = String(valor ?? '');
      if (/^[=+@\-\t\r]/.test(texto)) texto = "'" + texto;
      return '"' + texto.replace(/"/g, '""') + '"';
    };
    const lineas = [['ID', 'Cliente', 'Concepto', 'Fecha', 'Valor'].join(';')];
    for (const f of filas) lineas.push([f.id, f.persona, f.concepto, f.fecha, f.valor].map(celda).join(';'));
    const contenido = '\uFEFF' + lineas.join('\r\n');
    const archivo = new Blob([contenido], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(archivo);
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.download = `SistemaGimnasio_${this.tipo()}_${new Date().toISOString().slice(0, 10)}.csv`;
    enlace.click();
    URL.revokeObjectURL(url);
  }
}
