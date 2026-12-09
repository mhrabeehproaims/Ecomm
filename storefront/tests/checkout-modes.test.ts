import test from 'node:test';
import assert from 'node:assert/strict';
import { permitsIsolatedCheckout } from '../src/lib/sandbox-policy';
import { quoteSchema } from '../src/lib/customer-contracts';

test('non-transactional preview quote validates cleanly without quote_id or expires_at', () => {
  const preview = quoteSchema.omit({ quote_id: true, expires_at: true }).parse({
    currency: 'INR',
    subtotal_minor: 10000,
    discount_minor: 0,
    tax_minor: 1525,
    shipping_minor: 2500,
    total_minor: 12500,
    tax_inclusive: true,
    delivery: {
      charge_minor: 2500,
      distance_m: 1025,
      distance_km: '1.025',
      method: 'haversine',
      is_straight_line: true,
      rate_id: 1,
      rate_name: 'Local 0-5 km',
      min_distance_km: '0',
      max_distance_km: '5',
    },
    items: [
      {
        name: 'Cotton Shirt',
        quantity: 1,
        unit_minor: 10000,
        line_minor: 10000,
        discount_minor: 0,
        total_minor: 10000,
        tax_minor: 1525,
      },
    ],
  });

  assert.equal(preview.shipping_minor, 2500);
  assert.equal(preview.total_minor, 12500);
  assert.equal(permitsIsolatedCheckout('http://127.0.0.1:8000', false, { environment: 'isolated-storefront-test', database: 'isolated.sqlite', payments: 'disabled' }), false);
  assert.equal(permitsIsolatedCheckout('https://shop.vanthara.com', true, { environment: 'isolated-storefront-test', database: 'isolated.sqlite', payments: 'disabled' }), false);
});
