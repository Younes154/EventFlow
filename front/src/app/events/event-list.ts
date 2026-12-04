import { DatePipe } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { forkJoin } from 'rxjs';
import { EventItem, EventService, Registration } from './event.service';

@Component({
  selector: 'app-event-list',
  imports: [DatePipe],
  template: `
    <h1>Événements à venir</h1>

    @if (error()) {
      <p class="error" role="alert">{{ error() }}</p>
    } @else if (events() === null) {
      <p>Chargement…</p>
    } @else {
      <ul class="cards">
        @for (event of events(); track event.id) {
          <li class="card">
            <h2>{{ event.title }}</h2>
            <p>{{ event.startsAt | date: 'EEEE d MMMM y, HH:mm' }} · {{ event.location }}</p>
            <p class="muted">
              @if (event.remainingPlaces === 0) {
                <span class="badge full">Complet</span>
              } @else {
                {{ event.remainingPlaces }}
                {{ event.remainingPlaces === 1 ? 'place restante' : 'places restantes' }}
                sur {{ event.capacity }}
              }
              @if (registrationFor(event)) {
                <span class="badge registered">Inscrit</span>
              }
            </p>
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

  constructor() {
    const service = inject(EventService);
    forkJoin([service.list(), service.myRegistrations()]).subscribe({
      next: ([events, registrations]) => {
        this.events.set(events);
        this.registrations.set(registrations);
      },
      error: () =>
        this.error.set("Impossible de charger les événements. L'API est-elle démarrée ?"),
    });
  }

  protected registrationFor(event: EventItem): Registration | undefined {
    return this.registrations().find(
      (registration) => registration.event === `/api/events/${event.id}`,
    );
  }
}
