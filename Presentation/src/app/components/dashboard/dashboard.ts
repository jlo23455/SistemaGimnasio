import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { AuthService } from '../../shared/services/auth';

type ModuloId = 'planes' | 'clientes' | 'membresias' | 'pagos' | 'asistencias';
interface DefinicionModulo {
  id: ModuloId;
  nombre: string;
  descripcion: string;
  roles: number[];
  campos: { clave: string; nombre: string }[];
}
interface RespuestaPagina {
  success: boolean;
  data: Record<string, unknown>[];
  pagination: { page: number; limit: number; total: number };
}

@Component({
  selector: 'app-dashboard',
  imports: [RouterLink],
  templateUrl: './dashboard.html',
  styleUrl: './dashboard.css'
})
export class Dashboard implements OnInit {
  private readonly http = inject(HttpClient);
  readonly auth = inject(AuthService);
  readonly modulos: DefinicionModulo[] = [
    { id:'planes', nombre:'Planes', descripcion:'Catálogo de planes y precios', roles:[1,2,3], campos:[
      {clave:'id',nombre:'ID'}, {clave:'nombre',nombre:'Plan'}, {clave:'precio',nombre:'Precio (CRC)'},
      {clave:'duracion_meses',nombre:'Meses'}, {clave:'activo',nombre:'Activo'} ] },
    { id:'clientes', nombre:'Clientes', descripcion:'Directorio de clientes', roles:[1,2,3], campos:[
      {clave:'id',nombre:'ID'}, {clave:'nombre_completo',nombre:'Nombre'}, {clave:'username',nombre:'Usuario'},
      {clave:'telefono',nombre:'Teléfono'}, {clave:'activo',nombre:'Activo'} ] },
    { id:'membresias', nombre:'Membresías', descripcion:'Contrataciones y vigencias', roles:[1,3], campos:[
      {clave:'id',nombre:'ID'}, {clave:'cliente_nombre',nombre:'Cliente'}, {clave:'plan_nombre',nombre:'Plan'},
      {clave:'fecha_inicio',nombre:'Inicio'}, {clave:'fecha_vencimiento',nombre:'Vence'},
      {clave:'estado',nombre:'Estado'} ] },
    { id:'pagos', nombre:'Pagos', descripcion:'Historial de pagos', roles:[1,3], campos:[
      {clave:'id',nombre:'ID'}, {clave:'cliente_nombre',nombre:'Cliente'}, {clave:'monto',nombre:'Monto (CRC)'},
      {clave:'metodo_pago',nombre:'Método'}, {clave:'fecha_hora',nombre:'Fecha'} ] },
    { id:'asistencias', nombre:'Asistencias', descripcion:'Registro de entradas', roles:[1,2,3], campos:[
      {clave:'id',nombre:'ID'}, {clave:'cliente_nombre',nombre:'Cliente'},
      {clave:'fecha_entrada_local',nombre:'Fecha'}, {clave:'hora_entrada_local',nombre:'Hora'} ] }
  ];
  readonly visibles = computed(() => this.modulos.filter(
    modulo => modulo.roles.includes(this.auth.usuario()?.rol_id ?? 0)
  ));
  readonly activo = signal<ModuloId>('planes');
  readonly pagina = signal(1);
  readonly total = signal(0);
  readonly registros = signal<Record<string, unknown>[]>([]);
  readonly cargando = signal(false);
  readonly error = signal('');
  readonly seleccionado = computed(
    () => this.modulos.find(modulo => modulo.id === this.activo())!
  );

  ngOnInit(): void { this.cargar(); }

  cambiar(modulo: ModuloId): void {
    this.activo.set(modulo);
    this.pagina.set(1);
    this.cargar();
  }

  siguiente(): void {
    if (this.pagina() * 10 < this.total()) {
      this.pagina.update(valor => valor + 1);
      this.cargar();
    }
  }

  anterior(): void {
    if (this.pagina() > 1) {
      this.pagina.update(valor => valor - 1);
      this.cargar();
    }
  }

  cargar(): void {
    this.cargando.set(true);
    this.error.set('');
    const params = new HttpParams().set('page', this.pagina()).set('limit', 10);
    this.http.get<RespuestaPagina>(`/api/${this.activo()}`, { params }).subscribe({
      next: resultado => {
        this.registros.set(resultado.data ?? []);
        this.total.set(resultado.pagination?.total ?? 0);
        this.cargando.set(false);
      },
      error: (err: HttpErrorResponse) => {
        this.registros.set([]);
        this.total.set(0);
        this.cargando.set(false);
        this.error.set(err.status === 403
          ? 'Tu rol no tiene permisos para consultar este módulo.'
          : 'No pudimos cargar los registros. Comprueba que Business está funcionando.');
      }
    });
  }

  mostrar(valor: unknown): string {
    if (valor === null || valor === undefined || valor === '') return '—';
    if (typeof valor === 'boolean') return valor ? 'Sí' : 'No';
    return String(valor);
  }
}
