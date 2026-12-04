import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { EventList } from './event-list';

const event = (id: number, remainingPlaces: number) => ({
  id,
  title: `Événement ${id}`,
  description: null,
  startsAt: '2030-01-01T10:00:00+00:00',
  location: 'Salle 101',
  capacity: 3,
  remainingPlaces,
});

describe('EventList', () => {
  it('affiche les places restantes, « Complet » et « Inscrit »', async () => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    const fixture = TestBed.createComponent(EventList);
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/events').flush({ member: [event(1, 2), event(2, 0)], totalItems: 2 });
    http
      .expectOne('/api/registrations')
      .flush({ member: [{ id: 7, event: '/api/events/1' }], totalItems: 1 });
    await fixture.whenStable();

    const cards = [...(fixture.nativeElement as HTMLElement).querySelectorAll('.card')].map(
      (card) => card.textContent?.replace(/\s+/g, ' '),
    );
    expect(cards[0]).toContain('2 places restantes sur 3');
    expect(cards[0]).toContain('Inscrit');
    expect(cards[1]).toContain('Complet');
    expect(cards[1]).not.toContain('Inscrit');
  });
});
