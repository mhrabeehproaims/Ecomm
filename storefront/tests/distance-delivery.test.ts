import test from 'node:test';
import assert from 'node:assert/strict';
import { addressInput, addressSchema, quoteSchema } from '../src/lib/customer-contracts';

test('addressInput validates coordinate pairs and rejects partial or out-of-range coordinates', () => {
  const valid = addressInput.parse({
    phone: '9876543210',
    address_line1: '12 MG Road',
    city: 'Kochi',
    state: 'kerala (KL)',
    postal_code: '682001',
    latitude: '9.931233',
    longitude: '76.267304',
    location_source: 'map_picker',
    confirm_location: true,
  });
  assert.equal(valid.latitude, 9.931233);
  assert.equal(valid.longitude, 76.267304);

  assert.throws(() => addressInput.parse({
    phone: '9876543210',
    address_line1: '12 MG Road',
    city: 'Kochi',
    state: 'kerala (KL)',
    postal_code: '682001',
    latitude: 95,
    longitude: 76.26,
  }));

  assert.throws(() => addressInput.parse({
    phone: '9876543210',
    address_line1: '12 MG Road',
    city: 'Kochi',
    state: 'kerala (KL)',
    postal_code: '682001',
    latitude: 9.93,
  }));
});

test('quoteSchema parses authoritative distance-based delivery breakdown', () => {
  const parsed = quoteSchema.parse({
    quote_id: '00000000-0000-4000-8000-000000000001',
    currency: 'INR',
    subtotal_minor: 10000,
    discount_minor: 0,
    tax_minor: 1525,
    shipping_minor: 3000,
    total_minor: 13000,
    tax_inclusive: true,
    delivery: {
      charge_minor: 3000,
      distance_m: 7420,
      distance_km: '7.42',
      method: 'haversine',
      is_straight_line: true,
      rate_id: 2,
      rate_name: '5-10 km Standard',
      min_distance_km: '5',
      max_distance_km: '10',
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
  assert.equal(parsed.delivery?.distance_km, '7.42');
  assert.equal(parsed.shipping_minor, 3000);
  assert.equal(parsed.total_minor, 13000);

  const addr = addressSchema.parse({
    address_id: 1,
    phone: '9876543210',
    address_line1: '12 MG Road',
    city: 'Kochi',
    state: 'kerala (KL)',
    postal_code: '682001',
    latitude: '9.9312330',
    longitude: '76.2673040',
    is_default: 1,
  });
  assert.equal(addr.latitude, 9.931233);
  assert.equal(addr.is_default, true);
});
