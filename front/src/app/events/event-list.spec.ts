import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { AuthService } from '../core/auth.service';
import { EventList } from './event-list';

const event = (id: number, remainingPlaces: number, price = 0) => ({
  id,
  title: `Événement ${id}`,
  description: null,
  startsAt: '2030-01-01T10:00:00+00:00',
  location: 'Salle 101',
  capacity: 3,
  remainingPlaces,
  price,
});

describe('EventList', () => {
  let fixture: ComponentFixture<EventList>;
  let http: HttpTestingController;

  /** Répond aux deux lectures que fait la page : événements et inscriptions. */
  async function answerLoad(events: unknown[], registrations: unknown[]): Promise<void> {
    http.expectOne('/api/events').flush({ member: events });
    http.expectOne('/api/registrations').flush({ member: registrations });
    await fixture.whenStable();
  }

  function cards(): HTMLElement[] {
    return [...(fixture.nativeElement as HTMLElement).querySelectorAll<HTMLElement>('.card')];
  }

  function button(card: HTMLElement, label: string): HTMLButtonElement | undefined {
    return [...card.querySelectorAll('button')].find(
      (element) => element.textContent?.trim() === label,
    );
  }

  function text(card: HTMLElement): string {
    return card.textContent?.replace(/\s+/g, ' ') ?? '';
  }

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(EventList);
  });

  afterEach(() => localStorage.clear());

  /** Connecte un admin : seul le contenu du token compte pour l'écran. */
  function loginAsAdmin(): void {
    const payload = { username: 'admin@eventflow.test', roles: ['ROLE_ADMIN'], exp: 4102444800 };
    TestBed.inject(AuthService).login('admin@eventflow.test', 'password').subscribe();
    http.expectOne('/api/login').flush({ token: `x.${btoa(JSON.stringify(payload))}.x` });
  }

  /** Ouvre le formulaire du prix, saisit un montant en euros et l'envoie. */
  async function submitPrice(euros: string): Promise<void> {
    button(cards()[0], 'Modifier le prix')!.click();
    await fixture.whenStable();
    cards()[0].querySelector('input')!.value = euros;
    button(cards()[0], 'Enregistrer')!.click();
  }

  it('ne propose pas à un membre de modifier le prix', async () => {
    await answerLoad([event(1, 3, 1000)], []);

    expect(button(cards()[0], 'Modifier le prix')).toBeUndefined();
  });

  /** Ouvre le formulaire de création, remplit les champs donnés et l'envoie. */
  async function submitEvent(values: Record<string, string>): Promise<void> {
    button(page(), 'Créer un événement')!.click();
    await fixture.whenStable();
    const form = page().querySelector<HTMLFormElement>('.create-form')!;
    for (const [name, value] of Object.entries(values)) {
      form.querySelector<HTMLInputElement>(`[name=${name}]`)!.value = value;
    }
    button(form, 'Créer')!.click();
    await fixture.whenStable();
  }

  const concert = {
    title: ' Concert ',
    startsAt: '2030-06-15T20:30',
    location: 'Amphi A',
    capacity: '120',
    price: '12.5',
  };

  it('ne propose pas à un membre de créer un événement', async () => {
    await answerLoad([event(1, 3)], []);

    expect(button(page(), 'Créer un événement')).toBeUndefined();
  });

  it("crée l'événement saisi par l'admin puis relit la liste", async () => {
    loginAsAdmin();
    await answerLoad([], []);

    await submitEvent(concert);

    const post = http.expectOne({ method: 'POST', url: '/api/events' });
    expect(post.request.headers.get('Content-Type')).toBe('application/ld+json');
    expect(post.request.body).toEqual({
      title: 'Concert',
      location: 'Amphi A',
      startsAt: new Date('2030-06-15T20:30').toISOString(),
      capacity: 120,
      price: 1250,
      description: null,
    });
    post.flush({});
    await answerLoad([event(1, 3)], []);
    expect(page().querySelector('.create-form')).toBeNull();
    expect(page().querySelector('[role=status]')?.textContent).toContain('« Concert » a été créé.');
    expect(cards().length).toBe(1);
  });

  it.each([
    [{ startsAt: '2020-01-01T10:00' }, 'La date doit être dans le futur.'],
    [{ title: '   ' }, 'Le titre et le lieu sont obligatoires.'],
  ])('n’envoie rien à l’API si la saisie est refusée (%o)', async (wrong, message) => {
    loginAsAdmin();
    await answerLoad([], []);

    await submitEvent({ ...concert, ...wrong });

    http.expectNone('/api/events');
    expect(page().querySelector('.create-form [role=alert]')?.textContent).toContain(message);
  });

  it('ne crée qu’un événement si le formulaire part deux fois de suite', async () => {
    loginAsAdmin();
    await answerLoad([], []);
    await submitEvent({ ...concert, startsAt: '2020-01-01T10:00' });
    page().querySelector<HTMLInputElement>('[name=startsAt]')!.value = concert.startsAt;

    button(page(), 'Créer')!.click();
    button(page(), 'Créer')!.click();

    http.expectOne({ method: 'POST', url: '/api/events' });
  });

  it('garde la saisie et explique le refus de l’API', async () => {
    loginAsAdmin();
    await answerLoad([], []);

    await submitEvent(concert);
    http
      .expectOne('/api/events')
      .flush(
        { violations: [{ message: 'Au moins 50 centimes.' }] },
        { status: 422, statusText: 'Refus' },
      );
    await fixture.whenStable();

    expect(page().querySelector('.create-form [role=alert]')?.textContent).toContain(
      'Au moins 50 centimes.',
    );
    expect(page().querySelector<HTMLInputElement>('[name=location]')!.value).toBe('Amphi A');
  });

  it("envoie à l'API le nouveau prix saisi par l'admin, en centimes", async () => {
    loginAsAdmin();
    await answerLoad([event(1, 3, 1000)], []);

    await submitPrice('15.5');

    const patch = http.expectOne({ method: 'PATCH', url: '/api/events/1' });
    expect(patch.request.body).toEqual({ price: 1550 });
    expect(patch.request.headers.get('Content-Type')).toBe('application/merge-patch+json');
    patch.flush({});
    await answerLoad([event(1, 3, 1550)], []);
    expect(text(cards()[0])).toContain('15.50');
    expect(cards()[0].querySelector('form')).toBeNull();
  });

  it.each([
    [503, null, 'Stripe ne répond pas'],
    [422, { violations: [{ message: 'Au moins 50 centimes.' }] }, 'Au moins 50 centimes.'],
  ])('explique à l’admin pourquoi le prix n’a pas changé (%i)', async (status, body, message) => {
    loginAsAdmin();
    await answerLoad([event(1, 3, 1000)], []);

    await submitPrice('0.2');
    http.expectOne('/api/events/1').flush(body, { status, statusText: 'Refus' });
    await answerLoad([event(1, 3, 1000)], []);

    expect(cards()[0].querySelector('[role=alert]')?.textContent).toContain(message);
    expect(cards()[0].querySelector('form')).not.toBeNull();
  });

  it('affiche les places restantes, « Complet » et « Inscrit »', async () => {
    await answerLoad([event(1, 2), event(2, 0)], [{ id: 7, event: '/api/events/1' }]);

    expect(text(cards()[0])).toContain('2 places restantes sur 3');
    expect(text(cards()[0])).toContain('Inscrit');
    expect(text(cards()[1])).toContain('Complet');
    expect(text(cards()[1])).not.toContain('Inscrit');
    expect(cards()[1].querySelector('button')).toBeNull();
  });

  it('affiche le prix ou « Gratuit »', async () => {
    await answerLoad([event(1, 3), event(2, 3, 1050)], []);

    expect(text(cards()[0])).toContain('Gratuit');
    expect(text(cards()[1])).toContain('10.50');
  });

  it('inscrit puis annule sans recharger la page', async () => {
    await answerLoad([event(1, 3)], []);

    cards()[0].querySelector('button')!.click();
    http.expectOne({ method: 'POST', url: '/api/events/1/registrations' }).flush({});
    await answerLoad([event(1, 2)], [{ id: 7, event: '/api/events/1' }]);
    expect(text(cards()[0])).toContain('2 places restantes sur 3 Inscrit');

    button(cards()[0], 'Annuler')!.click();
    http.expectOne({ method: 'DELETE', url: '/api/registrations/7' }).flush(null);
    await answerLoad([event(1, 3)], []);
    expect(text(cards()[0])).not.toContain('Inscrit');
  });

  it('demande la page de paiement pour un événement payant', async () => {
    await answerLoad([event(1, 3, 1000)], []);

    cards()[0].querySelector('button')!.click();
    http
      .expectOne('/api/events/1/registrations')
      .flush({ id: 7, event: '/api/events/1', status: 'pending_payment' });

    http.expectOne({ method: 'POST', url: '/api/registrations/7/checkout' });
  });

  it.each([
    ['success', 'Merci'],
    ['cancelled', "Vous n'avez pas payé"],
  ])('affiche un message au retour de Stripe (%s)', async (payment, message) => {
    fixture.componentRef.setInput('payment', payment);
    await answerLoad([], []);

    const notice = (fixture.nativeElement as HTMLElement).querySelector('[role=status]');
    expect(notice?.textContent).toContain(message);
  });

  it('propose de payer une inscription en attente', async () => {
    await answerLoad(
      [event(1, 2, 1000)],
      [{ id: 7, event: '/api/events/1', status: 'pending_payment' }],
    );

    expect(text(cards()[0])).toContain('En attente de paiement');
    expect(text(cards()[0])).not.toContain('Inscrit');
    expect(text(cards()[0])).toContain('Payer');
  });

  it('explique que le paiement est indisponible et permet de réessayer', async () => {
    const pending = { id: 7, event: '/api/events/1', status: 'pending_payment' };
    await answerLoad([event(1, 2, 1000)], [pending]);

    cards()[0].querySelector('button')!.click();
    http
      .expectOne('/api/registrations/7/checkout')
      .flush(null, { status: 503, statusText: 'Service Unavailable' });
    await answerLoad([event(1, 2, 1000)], [pending]);

    expect(text(cards()[0])).toContain('Le paiement est indisponible pour le moment');
    expect(text(cards()[0])).toContain('Payer');
  });

  it('télécharge le billet d’une inscription confirmée', async () => {
    await answerLoad([event(1, 2)], [{ id: 7, event: '/api/events/1', status: 'confirmed' }]);

    button(cards()[0], 'Mon billet')!.click();

    http.expectOne({ method: 'GET', url: '/api/registrations/7/ticket' });
  });

  it('ne propose pas d’annuler une inscription payée', async () => {
    await answerLoad([event(1, 2, 1000)], [{ id: 7, event: '/api/events/1', status: 'paid' }]);

    expect(text(cards()[0])).toContain('Inscrit');
    expect(button(cards()[0], 'Annuler')).toBeUndefined();
  });

  it('masque les événements terminés, sauf ceux où je suis inscrit', async () => {
    const past = (id: number) => ({ ...event(id, 2, 1000), startsAt: '2020-01-01T10:00:00+00:00' });
    await answerLoad(
      [past(1), past(2), past(3), event(4, 3)],
      [
        { id: 7, event: '/api/events/2', status: 'paid' },
        { id: 8, event: '/api/events/3', status: 'pending_payment' },
      ],
    );

    expect(cards().map((card) => card.querySelector('h2')!.textContent)).toEqual([
      'Événement 4',
      'Événement 2',
      'Événement 3',
    ]);
    expect(text(cards()[1])).toContain('Terminé');
    expect(button(cards()[1], 'Mon billet')).toBeDefined();
    expect(text(cards()[2])).toContain('Terminé');
    expect(cards()[2].querySelector('button')).toBeNull();
  });

  /** Fait échouer le chargement en cours, comme quand l'API est arrêtée. */
  async function failLoad(): Promise<void> {
    const events = http.expectOne('/api/events');
    http.expectOne('/api/registrations');
    events.flush(null, { status: 504, statusText: 'Gateway Timeout' });
    await fixture.whenStable();
  }

  function page(): HTMLElement {
    return fixture.nativeElement as HTMLElement;
  }

  it('permet de réessayer quand le premier chargement échoue', async () => {
    await failLoad();
    expect(page().textContent).toContain('Impossible de charger les événements');
    expect(page().textContent).not.toContain('Chargement…');

    button(page(), 'Réessayer')!.click();
    await answerLoad([event(1, 3)], []);

    expect(cards().length).toBe(1);
    expect(page().querySelector('[role=alert]')).toBeNull();
  });

  it('garde la liste affichée quand un rechargement échoue, puis efface le message', async () => {
    await answerLoad([event(1, 3)], []);

    button(cards()[0], "S'inscrire")!.click();
    http.expectOne('/api/events/1/registrations').flush({});
    await failLoad();

    expect(cards().length).toBe(1);
    expect(page().textContent).toContain('Impossible de charger les événements');

    button(page(), 'Réessayer')!.click();
    await answerLoad([event(1, 2)], [{ id: 7, event: '/api/events/1' }]);

    expect(text(cards()[0])).toContain('Inscrit');
    expect(page().querySelector('[role=alert]')).toBeNull();
  });

  it("affiche le refus de l'API", async () => {
    await answerLoad([event(1, 1)], []);

    cards()[0].querySelector('button')!.click();
    http
      .expectOne('/api/events/1/registrations')
      .flush({ detail: 'Cet événement est complet.' }, { status: 409, statusText: 'Conflict' });
    await answerLoad([event(1, 0)], []);

    expect(cards()[0].querySelector('[role=alert]')?.textContent).toBe(
      'Cet événement est complet.',
    );
  });
});
