// Mesure de référence (séance 3), à relancer à l'identique après chaque optimisation.
// docker run --rm -i --network billetterie-solution_default -e BASE_URL=http://app:8080 \
//   -v "$PWD":/work -w /work grafana/k6 run --summary-export=perf/baseline.json k6/baseline.js
import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  vus: 20,
  duration: '1m',
  thresholds: {
    http_req_duration: ['p(95)<500'],
    http_req_failed: ['rate<0.01'],
  },
};

const BASE = __ENV.BASE_URL || 'http://localhost:8000';
const CITIES = ['Abidjan', 'Bouaké', 'Yamoussoukro', 'San-Pédro', 'Korhogo'];
const SORTS = ['starts_at', 'price', '-price', 'title'];

export default function () {
  const city = CITIES[Math.floor(Math.random() * CITIES.length)];
  const sort = SORTS[Math.floor(Math.random() * SORTS.length)];

  const list = http.get(`${BASE}/api/v1/events?filter[city]=${encodeURIComponent(city)}&sort=${sort}`, {
    tags: { name: 'liste' },
  });
  check(list, { 'liste 200': (r) => r.status === 200 });

  const ids = list.json('data.#.id') || [];
  if (ids.length > 0) {
    const id = ids[Math.floor(Math.random() * ids.length)];
    const detail = http.get(`${BASE}/api/v1/events/${id}`, { tags: { name: 'détail' } });
    check(detail, { 'détail 200': (r) => r.status === 200 });
  }

  sleep(1);
}
