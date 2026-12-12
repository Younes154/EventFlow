import { CurrencyPipe, DatePipe, DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, DestroyRef, inject, input, OnInit, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Router } from '@angular/router';
import {
  catchError,
  EMPTY,
  finalize,
  forkJoin,
  interval,
  Observable,
  of,
  switchMap,
  take,
  takeWhile,
  tap,
} from 'rxjs';
import { AuthService } from '../core/auth.service';
import { CreateEvent } from './create-event';
import { EventItem, EventService, Registration } from './event.service';

@Component({
  selector: 'app-event-list',
  imports: [CreateEvent, CurrencyPipe, DatePipe],
  template: `
    <h1>Événements</h1>

    @switch (payment()) {
      @case ('success') {
        <p class="notice" role="status">
          Merci ! « Inscrit » s'affiche dès que votre paiement est confirmé.
        </p>
      }
      @case ('cancelled') {
        <p class="notice" role="status">
          Vous n'avez pas payé. Votre place reste réservée 30 minutes : cliquez sur « Payer » pour
          réessayer.
        </p>
      }
    }

    <!-- La liste déjà chargée reste affichée sous le message : une panne passagère n'efface rien. -->
    @if (error()) {
      <p class="error" role="alert">{{ error() }}</p>
      <button type="button" (click)="retry()">Réessayer</button>
    }

    @if (events() === null) {
      @if (!error()) {
        <p>Chargement…</p>
      }
    } @else {
      @if (isAdmin()) {
        <app-create-event (created)="retry()" />
      }
      <ul class="cards">
        @for (event of visibleEvents(); track event.id) {
          @let registration = registrationFor(event);
          @let past = isPast(event);
          <li class="card">
            <h2>{{ event.title }}</h2>
            <p>{{ event.startsAt | date: 'EEEE d MMMM y, HH:mm' }} · {{ event.location }}</p>
            <p>{{ event.price === 0 ? 'Gratuit' : (event.price / 100 | currency: 'EUR') }}</p>
            @if (event.description) {
              <p class="description">{{ event.description }}</p>
            }
            <p class="muted">
              @if (past) {
                <span class="badge done">Terminé</span>
              } @else if (event.remainingPlaces === 0) {
                <span class="badge full">Complet</span>
              } @else {
                {{ event.remainingPlaces }}
                {{ event.remainingPlaces === 1 ? 'place restante' : 'places restantes' }}
                sur {{ event.capacity }}
              }
              @if (registration?.status === 'pending_payment') {
                @if (!past) {
                  <span class="badge pending">En attente de paiement</span>
                }
              } @else if (registration) {
                <span class="badge registered">Inscrit</span>
              }
            </p>
            @if (registration && registration.status !== 'pending_payment') {
              <button type="button" [disabled]="busy()" (click)="download(event, registration)">
                Mon billet
              </button>
            }
            @if (!past) {
              @if (registration?.status === 'pending_payment') {
                <button type="button" [disabled]="busy()" (click)="pay(event, registration!)">
                  Payer
                </button>
              }
              @if (registration ? registration.status !== 'paid' : event.remainingPlaces > 0) {
                <button
                  type="button"
                  [class.secondary]="registration"
                  [disabled]="busy()"
                  (click)="toggle(event)"
                >
                  {{ registration ? 'Annuler' : "S'inscrire" }}
                </button>
              }
            }
            @if (isAdmin() && !past) {
              @if (editedPrice() === event.id) {
                <form class="price-form" (submit)="savePrice($event, event, field.value)">
                  <label>
                    Nouveau prix en € (0 = gratuit)
                    <input
                      #field
                      type="number"
                      min="0"
                      max="999999.99"
                      step="0.01"
                      required
                      [value]="event.price / 100"
                    />
                  </label>
                  <button type="submit" [disabled]="busy()">Enregistrer</button>
                  <button type="button" class="secondary" (click)="editedPrice.set(null)">
                    Fermer
                  </button>
                </form>
              } @else {
                <p>
                  <button
                    type="button"
                    class="secondary"
                    [disabled]="busy()"
                    (click)="editedPrice.set(event.id)"
                  >
                    Modifier le prix
                  </button>
                </p>
              }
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
export class EventList implements OnInit {
  /** « ?payment=... » dans l'adresse, au retour de Stripe. Sert à afficher un message, jamais à confirmer. */
  readonly payment = input<string>();

  protected readonly events = signal<EventItem[] | null>(null);
  protected readonly registrations = signal<Registration[]>([]);
  protected readonly error = signal<string | null>(null);
  protected readonly actionError = signal<{ eventId: number; message: string } | null>(null);
  protected readonly busy = signal(false);
  /** L'événement dont l'admin modifie le prix. */
  protected readonly editedPrice = signal<number | null>(null);
  protected readonly isAdmin = inject(AuthService).isAdmin;

  /** Les événements à venir, puis les terminés où le membre est inscrit. */
  protected readonly visibleEvents = computed(() => {
    const events = this.events() ?? [];
    return [
      ...events.filter((event) => !this.isPast(event)),
      ...events.filter((event) => this.isPast(event) && this.registrationFor(event)),
    ];
  });

  private readonly service = inject(EventService);
  private readonly document = inject(DOCUMENT);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);

  constructor() {
    this.load().subscribe();
  }

  /** Stripe prévient l'API en quelques secondes : on relit la liste jusqu'à la confirmation, 20 s au plus. */
  ngOnInit(): void {
    if (this.payment() !== 'success') {
      return;
    }
    interval(2000)
      .pipe(
        take(10),
        takeWhile(() => this.registrations().some(({ status }) => status === 'pending_payment')),
        switchMap(() => this.load()),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe();
  }

  /** Inscrit l'utilisateur (et l'envoie payer si l'événement est payant), ou annule son inscription. */
  protected toggle(event: EventItem): void {
    const registration = this.registrationFor(event);
    this.run(
      event,
      registration
        ? this.service.cancel(registration.id)
        : this.service
            .register(event.id)
            .pipe(
              switchMap((created) =>
                created.status === 'pending_payment' ? this.goToPayment(created) : of(null),
              ),
            ),
    );
  }

  protected retry(): void {
    this.error.set(null);
    this.load().subscribe();
  }

  protected pay(event: EventItem, registration: Registration): void {
    this.run(event, this.goToPayment(registration));
  }

  protected download(event: EventItem, registration: Registration): void {
    this.run(event, this.service.ticket(registration.id).pipe(tap((pdf) => this.save(pdf))));
  }

  protected savePrice(submit: Event, event: EventItem, euros: string): void {
    submit.preventDefault();
    const price = Math.round(Number(euros) * 100);
    this.run(
      event,
      this.service.updatePrice(event.id, price).pipe(tap(() => this.editedPrice.set(null))),
      priceErrorMessage,
    );
  }

  private save(pdf: Blob): void {
    const link = this.document.createElement('a');
    link.href = URL.createObjectURL(pdf);
    link.download = 'billet.pdf';
    link.click();
    URL.revokeObjectURL(link.href);
  }

  /** Quitte le site pour la page Stripe : inutile de relire la liste ensuite. */
  private goToPayment(registration: Registration): Observable<never> {
    return this.service.checkout(registration.id).pipe(
      switchMap((url) => {
        this.document.location.href = url;
        return EMPTY;
      }),
    );
  }

  /** Lance une action, affiche son erreur éventuelle, puis relit la liste pour montrer les vraies places. */
  private run(event: EventItem, action: Observable<unknown>, describe = errorMessage): void {
    this.busy.set(true);
    this.actionError.set(null);
    // Retire « ?payment=... » : le message de retour n'est plus d'actualité.
    this.router.navigate([], { replaceUrl: true });

    action
      .pipe(
        catchError((error: HttpErrorResponse) => {
          this.actionError.set({ eventId: event.id, message: describe(error) });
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
        this.error.set(null);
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
  if (error.status === 503) {
    return 'Le paiement est indisponible pour le moment. Votre place est réservée : réessayez dans quelques minutes.';
  }
  return error.status === 404
    ? "Cet événement ou cette inscription n'existe plus."
    : 'Une erreur est survenue. Réessayez plus tard.';
}

/** Erreurs du changement de prix, écrites pour l'admin. */
function priceErrorMessage(error: HttpErrorResponse): string {
  if (error.status === 422) {
    return error.error.violations[0].message;
  }
  if (error.status === 503) {
    return "Stripe ne répond pas : le prix n'a pas été modifié. Réessayez dans quelques minutes.";
  }
  return errorMessage(error);
}
