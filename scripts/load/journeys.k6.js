/* global __ENV */
// S10.2 Load test for staging (decision 2: 200 people at once to start). Run with k6:
//   BASE_URL=https://staging.example k6 run scripts/load/journeys.k6.js
// Public pages only by default; set INVESTOR_COOKIE to a signed-in session cookie to include the pitch feed.
import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
    scenarios: {
        visitors: { executor: 'ramping-vus', startVUs: 0, stages: [{ duration: '2m', target: 200 }, { duration: '5m', target: 200 }, { duration: '1m', target: 0 }] },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        // Server time: the 2-second page target on 4G leaves about half a second for the server.
        http_req_duration: ['p(95)<500'],
    },
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const PAGES = ['/', '/impact', '/stories', '/funding-report', '/diaspora', '/startups', '/learn/courses'];

export default function () {
    for (const page of PAGES) {
        const res = http.get(BASE + page, { headers: { 'Accept-Encoding': 'gzip' } });
        check(res, { [`${page} ok`]: (r) => r.status < 400 });
        sleep(1 + Math.random() * 2);
    }
    if (__ENV.INVESTOR_COOKIE) {
        const res = http.get(`${BASE}/investor/pitches`, { headers: { Cookie: __ENV.INVESTOR_COOKIE } });
        check(res, { 'pitch feed ok': (r) => r.status === 200 });
    }
}
