import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Preferences } from '@capacitor/preferences';
import { AuthService } from '../../shared/services/auth';

interface NotaEntrenamiento {
  id: string;
  titulo: string;
  detalle: string;
  fecha: string;
}

@Component({
  selector: 'app-bitacora',
  imports: [RouterLink],
  templateUrl: './bitacora.html',
  styleUrl: './bitacora.css'
})
export class Bitacora implements OnInit {
  readonly auth = inject(AuthService);
  readonly titulo = signal('');
  readonly detalle = signal('');
  readonly notas = signal<NotaEntrenamiento[]>([]);
  readonly aviso = signal('');
  readonly error = signal('');
  readonly guardando = signal(false);

  // La clave impide mezclar anotaciones de distintos usuarios o gimnasios
  // en el mismo dispositivo. No constituye cifrado ni control de acceso.
  private get clave(): string {
    const usuario = this.auth.usuario();
    return `sg_bitacora_${usuario?.gimnasio_id ?? 0}_${usuario?.id ?? 0}`;
  }

  async ngOnInit(): Promise<void> {
    await this.cargar();
  }

  async cargar(): Promise<void> {
    this.error.set('');
    if (!this.auth.usuario()) {
      this.error.set('La sesión debe estar cargada para ver las notas locales.');
      return;
    }
    try {
      const { value } = await Preferences.get({ key: this.clave });
      const datos: unknown = value ? JSON.parse(value) : [];
      this.notas.set(Array.isArray(datos) ? datos as NotaEntrenamiento[] : []);
    } catch {
      this.error.set('No fue posible cargar las notas guardadas en el dispositivo.');
    }
  }

  async guardar(): Promise<void> {
    this.aviso.set('');
    this.error.set('');
    const titulo = this.titulo().trim();
    const detalle = this.detalle().trim();
    if (!titulo || !detalle) {
      this.error.set('Escribe un título y una descripción del entrenamiento.');
      return;
    }
    if (titulo.length > 100 || detalle.length > 500) {
      this.error.set('El título admite 100 caracteres y la descripción 500.');
      return;
    }
    this.guardando.set(true);
    try {
      const nota: NotaEntrenamiento = {
        id: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
        titulo,
        detalle,
        fecha: new Date().toISOString()
      };
      const resultado = [nota, ...this.notas()].slice(0, 50);
      await Preferences.set({ key: this.clave, value: JSON.stringify(resultado) });
      this.notas.set(resultado);
      this.titulo.set('');
      this.detalle.set('');
      this.aviso.set('Anotación guardada en este dispositivo.');
    } catch {
      this.error.set('No se pudo guardar la nota en el dispositivo.');
    } finally {
      this.guardando.set(false);
    }
  }

  async eliminar(id: string): Promise<void> {
    this.error.set('');
    this.aviso.set('');
    try {
      const restantes = this.notas().filter(nota => nota.id !== id);
      await Preferences.set({ key: this.clave, value: JSON.stringify(restantes) });
      this.notas.set(restantes);
      this.aviso.set('Anotación eliminada.');
    } catch {
      this.error.set('No se pudo eliminar la anotación.');
    }
  }

  actualizarTitulo(evento: Event): void {
    this.titulo.set((evento.target as HTMLInputElement).value);
  }

  actualizarDetalle(evento: Event): void {
    this.detalle.set((evento.target as HTMLTextAreaElement).value);
  }
}
