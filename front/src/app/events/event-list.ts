import { CurrencyPipe, DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { catchError, EMPTY, finalize, forkJoin, Observable, of, switchMap, tap } from 'rxjs';
import { EventItem, EventService, Registration } from './event.service';

@Component({
  selector: 'app-event-list',
  imports: [CurrencyPipe, DatePipe],
  template: `
    <h1>Événements à venir</h1>

    @if (error()) {
      <p class="error" role="alert">{{ error() }}</p>
    } @else if (events() === null) {
      <p>Chargement…</p>
    } @else {
      <ul class="cards">
        @for (event of events(); track event.id) {
          @let registration = registrationFor(event);
          <li class="card">
            <h2>{{ event.title }}</h2>
            <p>{{ event.startsAt | date: 'EEEE d MMMM y, HH:mm' }} · {{ event.location }}</p>
            <p>{{ event.price === 0 ? 'Gratuit' : (event.price / 100 | currency: 'EUR') }}</p>
            <p class="muted">
              @if (event.remainingPlaces === 0) {
                <span class="badge full">Complet</span>
              } @else {
                {{ event.remainingPlaces }}
                {{ event.remainingPlaces === 1 ? 'place restante' : 'places restantes' }}
                sur {{ event.capacity }}
              }
              @if (registration) {
                <span class="badge registered">Inscrit</span>
              }
            </p>
            @if (registration || (event.remainingPlaces > 0 && !isPast(event))) {
              <button
                type="button"
                [class.secondary]="registration"
                [disabled]="busy()"
                (click)="toggle(event)"
              >
                {{ registration ? 'Annuler' : "S'inscrire" }}
              </button>
            }
            @if (actionError()?.eventId === event.id) {
              <p class="error" role="alert">{{ actionError()?.message }}</p>
            }
          </li>
        } @empty {
          <li>Aucun événement pour le moment.</li>
        }
      </ul>
    }
  `,
})
export class EventList {
  protected readonly events = signal<EventItem[] | null>(null);
  protected readonly registrations = signal<Registration[]>([]);
  protected readonly error = signal<string | null>(null);
  protected readonly actionError = signal<{ eventId: number; message: string } | null>(null);
  protected readonly busy = signal(false);

  private readonly service = inject(EventService);

  constructor() {
    this.load().subscribe();
  }

  /** Inscrit l'utilisateur, ou annule son inscription, puis relit la liste pour afficher les vraies places. */
  protected toggle(event: EventItem): void {
    const registration = this.registrationFor(event);
    this.busy.set(true);
    this.actionError.set(null);

    (registration ? this.service.cancel(registration.id) : this.service.register(event.id))
      .pipe(
        catchError((error: HttpErrorResponse) => {
          this.actionError.set({ eventId: event.id, message: errorMessage(error) });
          return of(null);
        }),
        switchMap(() => this.load()),
        finalize(() => this.busy.set(false)),
      )
      .subscribe();
  }

  protected isPast(event: EventItem): boolean {
    return new Date(event.startsAt) <= new Date();
  }

  protected registrationFor(event: EventItem): Registration | undefined {
    return this.registrations().find(
      (registration) => registration.event === `/api/events/${event.id}`,
    );
  }

  private load(): Observable<unknown> {
    return forkJoin([this.service.list(), this.service.myRegistrations()]).pipe(
      tap(([events, registrations]) => {
        this.events.set(events);
        this.registrations.set(registrations);
      }),
      catchError(() => {
        this.error.set("Impossible de charger les événements. L'API est-elle démarrée ?");
        return EMPTY;
      }),
    );
  }
}

/** Un refus (409) porte un message écrit pour l'utilisateur ; les autres erreurs, non. */
function errorMessage(error: HttpErrorResponse): string {
  if (error.status === 409) {
    return error.error.detail;
  }
  return error.status === 404
    ? "Cet événement ou cette inscription n'existe plus."
    : 'Une erreur est survenue. Réessayez plus tard.';
}
