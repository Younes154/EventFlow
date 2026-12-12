import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';

/** Forme d'un Event renvoyé par l'API (voir api/src/Entity/Event.php). */
export interface EventItem {
  id: number;
  title: string;
  description: string | null;
  startsAt: string;
  location: string;
  capacity: number;
  remainingPlaces: number;
  /** En centimes, 0 si l'événement est gratuit. */
  price: number;
}

/** Ce que l'admin saisit pour créer un événement. */
export type NewEvent = Omit<EventItem, 'id' | 'remainingPlaces'>;

/** Inscription de l'utilisateur connecté (voir api/src/Entity/Registration.php). */
export interface Registration {
  id: number;
  /** Adresse de l'événement dans l'API, par exemple « /api/events/3 ». */
  event: string;
  status: 'pending_payment' | 'confirmed' | 'paid';
}

/** Collection au format JSON-LD / Hydra renvoyée par API Platform. */
interface HydraCollection<T> {
  member: T[];
  totalItems: number;
}

@Injectable({ providedIn: 'root' })
export class EventService {
  private readonly http = inject(HttpClient);

  list(): Observable<EventItem[]> {
    return this.http
      .get<HydraCollection<EventItem>>('/api/events')
      .pipe(map((collection) => collection.member));
  }

  myRegistrations(): Observable<Registration[]> {
    return this.http
      .get<HydraCollection<Registration>>('/api/registrations')
      .pipe(map((collection) => collection.member));
  }

  register(eventId: number): Observable<Registration> {
    return this.http.post<Registration>(`/api/events/${eventId}/registrations`, null);
  }

  /** Renvoie l'adresse de la page de paiement Stripe. */
  checkout(registrationId: number): Observable<string> {
    return this.http
      .post<{ url: string }>(`/api/registrations/${registrationId}/checkout`, null)
      .pipe(map(({ url }) => url));
  }

  /** Billet PDF. Passe par HttpClient et non par un lien, car l'API attend le JWT. */
  ticket(registrationId: number): Observable<Blob> {
    return this.http.get(`/api/registrations/${registrationId}/ticket`, { responseType: 'blob' });
  }

  /** Réservé à l'admin, l'API le vérifie. */
  create(event: NewEvent): Observable<unknown> {
    return this.http.post('/api/events', event, {
      headers: { 'Content-Type': 'application/ld+json' },
    });
  }

  /** Réservé à l'admin, l'API le vérifie. Le prix est en centimes. */
  updatePrice(eventId: number, price: number): Observable<unknown> {
    return this.http.patch(
      `/api/events/${eventId}`,
      { price },
      { headers: { 'Content-Type': 'application/merge-patch+json' } },
    );
  }

  cancel(registrationId: number): Observable<unknown> {
    return this.http.delete(`/api/registrations/${registrationId}`);
  }
}
