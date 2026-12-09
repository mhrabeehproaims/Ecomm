import { describe, it, beforeEach, afterEach } from 'node:test';
import assert from 'node:assert/strict';
import { emitGa4Ecommerce, getAnalyticsConsent, isGa4Configured, isGa4Enabled, setAnalyticsConsent, withdrawAnalyticsConsent } from '../src/lib/analytics';

describe('GA4 analytics guard & e-commerce event contract', () => {
  const originalEnv = process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID;
  const originalNodeEnv = process.env.NODE_ENV;
  const originalWindow = globalThis.window;

  beforeEach(() => {
    delete process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID;
  });

  afterEach(() => {
    const env = process.env as Record<string, string | undefined>;
    if (originalEnv === undefined) delete env.NEXT_PUBLIC_GA4_MEASUREMENT_ID;
    else env.NEXT_PUBLIC_GA4_MEASUREMENT_ID = originalEnv;
    if (originalNodeEnv === undefined) delete env.NODE_ENV;
    else env.NODE_ENV = originalNodeEnv;
    globalThis.window = originalWindow;
  });

  it('stays disabled when GA4 measurement ID is absent or invalid', () => {
    assert.equal(isGa4Configured(), false);
    process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID = 'invalid-id';
    assert.equal(isGa4Configured(), false);
    process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID = 'G-ABC123DEF';
    assert.equal(isGa4Configured(), true);
  });

  it('never fires GA4 inside test mode or without user consent', () => {
    process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID = 'G-ABC123DEF';
    const recorded: unknown[] = [];
    const store = new Map<string, string>();
    globalThis.window = {
      localStorage: { getItem: (k: string) => store.get(k) ?? null, setItem: (k: string, v: string) => { store.set(k, v); } },
      sessionStorage: { getItem: (k: string) => store.get(k) ?? null, setItem: (k: string, v: string) => { store.set(k, v); } },
      gtag: (...args: unknown[]) => recorded.push(args),
    } as unknown as Window & typeof globalThis;

    // Even if window exists cleanly, NODE_ENV=test blocks GA4 loading
    assert.equal(isGa4Enabled(), false);

    // Non-test mode still requires granted consent
    (process.env as Record<string, string | undefined>).NODE_ENV = 'production';
    Object.defineProperty(globalThis, 'navigator', { value: { webdriver: false }, configurable: true });
    assert.equal(isGa4Enabled(), false);

    store.set('vanthara_analytics_consent', 'granted');
    assert.equal(isGa4Enabled(), true);

    emitGa4Ecommerce({
      event: 'purchase',
      transaction_id: 'VAN0000042',
      currency: 'INR',
      value: 2599,
      tax: 396.46,
      shipping: 0,
      items: [{ item_id: 'VNT-KR-01-M', item_name: 'Silk Kurta', price: 2599, quantity: 1 }],
    });

    // Repeat emission for identical transaction_id must be deduplicated
    emitGa4Ecommerce({
      event: 'purchase',
      transaction_id: 'VAN0000042',
      currency: 'INR',
      value: 2599,
      items: [{ item_id: 'VNT-KR-01-M', item_name: 'Silk Kurta', price: 2599, quantity: 1 }],
    });

    assert.equal(recorded.length, 1);
    const [kind, name, payload] = recorded[0] as [string, string, Record<string, unknown>];
    assert.equal(kind, 'event');
    assert.equal(name, 'purchase');
    assert.equal(payload.transaction_id, 'VAN0000042');
    assert.equal(payload.currency, 'INR');
    assert.equal('email' in payload, false);
    assert.equal('phone' in payload, false);
  });

  it('supports explicit consent grant and complete withdrawal cleanup', () => {
    process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID = 'G-ABC123DEF';
    (process.env as Record<string, string | undefined>).NODE_ENV = 'production';
    Object.defineProperty(globalThis, 'navigator', { value: { webdriver: false }, configurable: true });

    const local = new Map<string, string>();
    const session = new Map<string, string>([['vanthara_sid', 'vs_session_123456'], ['vanthara_ga4_purchases', '["VAN1"]']]);
    const calls: unknown[] = [];
    const winObj: Record<string, unknown> = {
      localStorage: { getItem: (k: string) => local.get(k) ?? null, setItem: (k: string, v: string) => { local.set(k, v); } },
      sessionStorage: {
        getItem: (k: string) => session.get(k) ?? null,
        setItem: (k: string, v: string) => { session.set(k, v); },
        removeItem: (k: string) => { session.delete(k); },
      },
      gtag: (...args: unknown[]) => calls.push(args),
      __vantharaGa4Loaded: true,
    };
    globalThis.window = winObj as unknown as Window & typeof globalThis;

    assert.equal(getAnalyticsConsent(), 'unset');
    assert.equal(isGa4Enabled(), false);

    setAnalyticsConsent('granted');
    assert.equal(getAnalyticsConsent(), 'granted');
    assert.equal(isGa4Enabled(), true);

    withdrawAnalyticsConsent();
    assert.equal(getAnalyticsConsent(), 'denied');
    assert.equal(isGa4Enabled(), false);
    assert.equal(winObj['ga-disable-G-ABC123DEF'], true);
    assert.equal(session.has('vanthara_sid'), false);
    assert.equal(session.has('vanthara_ga4_purchases'), false);
    assert.ok(calls.some((c) => Array.isArray(c) && c[0] === 'consent' && c[1] === 'update'));
  });
});
