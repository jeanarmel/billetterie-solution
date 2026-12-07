// Scénario « trafic courant » (séance 7, BIL-702) : des visiteurs parcourent le catalogue.
// docker run --rm -i --network billetterie-solution_default -e BASE_URL=http://app:8080 \
//   -v "$PWD":/work -w /work grafana/k6 run --summary-export=perf/catalogue.json k6/catalogue.js
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE_URL || 'http://localhost:8000';
const CITIES = ['Abidjan', 'Bouaké', 'Yamoussoukro', 'San-Pédro', 'Korhogo'];
const SORTS = ['starts_at', 'price', '-price', 'title'];
const WORDS = ['festival', 'spectacle', 'forum', 'match', 'nuit', 'tournée'];
const pick = (list) => list[Math.floor(Math.random() * list.length)];

export const options = {
  scenarios: {
    catalogue: {
      executor: 'ramping-vus',
      stages: [
        { duration: '30s', target: 50 },   // montée
        { duration: '2m', target: 50 },    // plateau
        { duration: '30s', target: 0 },    // descente
      ],
    },
  },
  thresholds: {
    http_req_duration: ['p(95)<300'],
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
  },
};

export default function () {
  // 1. Liste filtrée (ville, tri, une des trois premières pages)
  const list = http.get(
    `${BASE}/api/v1/events?filter[city]=${encodeURIComponent(pick(CITIES))}&sort=${pick(SORTS)}&page=${1 + Math.floor(Math.random() * 3)}`,
    { tags: { name: 'liste' } },
  );
  check(list, { 'liste 200': (r) => r.status === 200 });
  sleep(Math.random() * 2 + 1);   // temps de lecture

  // 2. Détail d'un événement de la page
  const ids = list.json('data.#.id') || [];
  if (ids.length > 0) {
    const detail = http.get(`${BASE}/api/v1/events/${pick(ids)}`, { tags: { name: 'détail' } });
    check(detail, { 'détail 200': (r) => r.status === 200 });
    sleep(Math.random() * 2 + 1);
  }

  // 3. Recherche plein texte
  const search = http.get(`${BASE}/api/v1/events?q=${encodeURIComponent(pick(WORDS))}`, { tags: { name: 'recherche' } });
  check(search, { 'recherche 200': (r) => r.status === 200 });
  sleep(Math.random() * 2 + 1);
}
