import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, output, signal } from '@angular/core';
import { finalize } from 'rxjs';
import { EventService, NewEvent } from './event.service';

/** Formulaire de l'admin pour créer un événement. L'API revérifie les droits et les valeurs. */
@Component({
  selector: 'app-create-event',
  template: `
    @if (opened()) {
      <form class="create-form" (submit)="create($event)">
        <h2>Nouvel événement</h2>
        <label>Titre <input name="title" required maxlength="255" /></label>
        <label>
          Date et heure
          <input name="startsAt" type="datetime-local" required max="2100-12-31T23:59" />
        </label>
        <label>Lieu <input name="location" required maxlength="255" /></label>
        <label>
          Nombre de places
          <input name="capacity" type="number" min="1" max="100000" value="50" required />
        </label>
        <label>
          Prix en € (0 = gratuit)
          <input
            name="price"
            type="number"
            min="0"
            max="999999.99"
            step="0.01"
            value="0"
            required
          />
        </label>
        <label
          >Description (facultatif)
          <textarea name="description" rows="3" maxlength="2000"></textarea>
        </label>
        @if (error()) {
          <p class="error" role="alert">{{ error() }}</p>
        }
        <button type="submit" [disabled]="busy()">Créer</button>
        <button type="button" class="secondary" (click)="opened.set(false)">Fermer</button>
      </form>
    } @else {
      @if (createdTitle()) {
        <p class="notice" role="status">« {{ createdTitle() }} » a été créé.</p>
      }
      <button type="button" (click)="open()">Créer un événement</button>
    }
  `,
})
export class CreateEvent {
  /** La liste doit être relue : un événement vient d'être ajouté. */
  readonly created = output<void>();

  protected readonly opened = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly createdTitle = signal<string | null>(null);

  private readonly service = inject(EventService);

  protected open(): void {
    this.error.set(null);
    this.createdTitle.set(null);
    this.opened.set(true);
  }

  protected create(submit: Event): void {
    submit.preventDefault();
    // Le bouton n'est grisé qu'à l'affichage suivant : un double envoi créerait deux événements.
    if (this.busy()) {
      return;
    }
    const data = new FormData(submit.target as HTMLFormElement);
    const field = (name: string) => String(data.get(name)).trim();

    // Saisie dans le fuseau du navigateur, envoyée à l'API avec l'heure universelle.
    const startsAt = new Date(field('startsAt'));
    const event: Omit<NewEvent, 'startsAt'> = {
      title: field('title'),
      location: field('location'),
      capacity: Number(field('capacity')),
      price: Math.round(Number(field('price')) * 100),
      description: field('description') || null,
    };

    if (!event.title || !event.location) {
      this.error.set('Le titre et le lieu sont obligatoires.');
      return;
    }
    // Un événement passé n'apparaît pas dans la liste : l'admin croirait que rien ne s'est passé.
    if (!(startsAt > new Date())) {
      this.error.set('La date doit être dans le futur.');
      return;
    }

    this.busy.set(true);
    this.error.set(null);
    this.service
      .create({ ...event, startsAt: startsAt.toISOString() })
      .pipe(finalize(() => this.busy.set(false)))
      .subscribe({
        next: () => {
          this.opened.set(false);
          this.createdTitle.set(event.title);
          this.created.emit();
        },
        error: (error: HttpErrorResponse) => this.error.set(errorMessage(error)),
      });
  }
}

function errorMessage(error: HttpErrorResponse): string {
  return error.status === 422
    ? error.error.violations[0].message
    : "L'événement n'a pas été créé. Réessayez plus tard.";
}
