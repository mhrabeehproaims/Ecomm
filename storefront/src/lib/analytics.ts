'use client';

export type FirstPartyEventName =
  | 'session_start'
  | 'page_view'
  | 'view_item'
  | 'search'
  | 'search_no_results'
  | 'add_to_cart'
  | 'remove_from_cart'
  | 'begin_checkout';

export type Ga4Item = {
  item_id: string;
  item_name: string;
  item_category?: string | null;
  item_brand?: string | null;
  item_variant?: string | null;
  price?: number;
  quantity?: number;
  index?: number;
};

export type Ga4EcommercePayload =
  | { event: 'view_item_list'; item_list_id?: string; item_list_name: string; items: Ga4Item[] }
  | { event: 'select_item'; item_list_id?: string; item_list_name: string; items: Ga4Item[] }
  | { event: 'view_item'; currency: 'INR'; value: number; items: Ga4Item[] }
  | { event: 'add_to_cart'; currency: 'INR'; value: number; items: Ga4Item[] }
  | { event: 'remove_from_cart'; currency: 'INR'; value: number; items: Ga4Item[] }
  | { event: 'begin_checkout'; currency: 'INR'; value: number; coupon?: string; items: Ga4Item[] }
  | { event: 'purchase'; transaction_id: string; currency: 'INR'; value: number; tax?: number; shipping?: number; coupon?: string; items: Ga4Item[] }
  | { event: 'refund'; transaction_id: string; currency: 'INR'; value: number; items?: Ga4Item[] };

const SESSION_KEY = 'vanthara_sid';
const SESSION_STARTED_KEY = 'vanthara_sid_started';
const CONSENT_KEY = 'vanthara_analytics_consent';
const SENT_PURCHASES_KEY = 'vanthara_ga4_purchases';
const GA4_ID_PATTERN = /^G-[A-Z0-9]{6,16}$/;

let recentKey = '';
let recentAt = 0;

export function getAnalyticsSessionId(): string {
  if (typeof window === 'undefined') return '';
  try {
    let existing = window.sessionStorage.getItem(SESSION_KEY) || '';
    if (!/^[A-Za-z0-9_-]{12,64}$/.test(existing)) {
      existing = `vs_${crypto.randomUUID().replace(/-/g, '')}`;
      window.sessionStorage.setItem(SESSION_KEY, existing);
    }
    return existing;
  } catch {
    return '';
  }
}

export type AnalyticsConsentChoice = 'granted' | 'denied' | 'unset';

export function getAnalyticsConsent(): AnalyticsConsentChoice {
  if (typeof window === 'undefined') return 'unset';
  try {
    const val = window.localStorage.getItem(CONSENT_KEY);
    if (val === 'granted' || val === 'denied') return val;
    return 'unset';
  } catch {
    return 'unset';
  }
}

export function setAnalyticsConsent(choice: 'granted' | 'denied'): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(CONSENT_KEY, choice);
  } catch {
    // ignore storage failures
  }

  const measurementId = (process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID || '').trim();
  const win = window as unknown as Record<string, unknown> & { gtag?: (...args: unknown[]) => void };

  if (choice === 'denied') {
    if (measurementId) {
      win[`ga-disable-${measurementId}`] = true;
    }
    if (typeof win.gtag === 'function') {
      win.gtag('consent', 'update', { analytics_storage: 'denied' });
    }
    try {
      window.sessionStorage.removeItem(SESSION_KEY);
      window.sessionStorage.removeItem(SESSION_STARTED_KEY);
      window.sessionStorage.removeItem(SENT_PURCHASES_KEY);
    } catch {
      // ignore storage failures
    }
    if (typeof document !== 'undefined') {
      for (const name of ['_ga', '_gid', '_gat']) {
        document.cookie = `${name}=; Max-Age=0; path=/; SameSite=Lax`;
      }
    }
    return;
  }

  if (measurementId) {
    delete win[`ga-disable-${measurementId}`];
  }
  if (typeof win.gtag === 'function') {
    win.gtag('consent', 'update', { analytics_storage: 'granted' });
  }
  ensureGa4Initialized();
}

export function withdrawAnalyticsConsent(): void {
  setAnalyticsConsent('denied');
}

export function isGa4Configured(): boolean {
  const id = (process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID || '').trim();
  return GA4_ID_PATTERN.test(id);
}

export function isGa4Enabled(): boolean {
  if (typeof window === 'undefined') return false;
  if (process.env.NODE_ENV === 'test') return false;
  if (navigator.webdriver === true) return false;
  if (!isGa4Configured()) return false;
  const measurementId = (process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID || '').trim();
  const win = window as unknown as Record<string, unknown>;
  if (win[`ga-disable-${measurementId}`] === true) return false;
  return getAnalyticsConsent() === 'granted';
}

export function ensureGa4Initialized(): void {
  if (!isGa4Enabled()) return;
  const measurementId = (process.env.NEXT_PUBLIC_GA4_MEASUREMENT_ID || '').trim();
  const win = window as unknown as { dataLayer?: unknown[]; gtag?: (...args: unknown[]) => void; __vantharaGa4Loaded?: boolean };
  if (win.__vantharaGa4Loaded) return;
  win.__vantharaGa4Loaded = true;
  win.dataLayer = win.dataLayer || [];
  win.gtag = function gtag(...args: unknown[]) {
    win.dataLayer?.push(args);
  };
  win.gtag('js', new Date());
  win.gtag('config', measurementId, { anonymize_ip: true, send_page_view: false });

  const script = document.createElement('script');
  script.async = true;
  script.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(measurementId)}`;
  document.head.appendChild(script);
}

export function emitGa4Ecommerce(payload: Ga4EcommercePayload): void {
  if (!isGa4Enabled()) return;
  const win = window as unknown as { gtag?: (...args: unknown[]) => void };
  if (typeof win.gtag !== 'function') return;

  if (payload.event === 'purchase') {
    try {
      const seen = JSON.parse(window.sessionStorage.getItem(SENT_PURCHASES_KEY) || '[]') as string[];
      if (seen.includes(payload.transaction_id)) return;
      window.sessionStorage.setItem(SENT_PURCHASES_KEY, JSON.stringify([...seen.slice(-20), payload.transaction_id]));
    } catch {
      // ignore storage errors
    }
  }

  const { event, ...params } = payload;
  win.gtag('event', event, params);
}

function detectDeviceCategory(): 'mobile' | 'tablet' | 'desktop' | 'unknown' {
  if (typeof navigator === 'undefined') return 'unknown';
  const ua = navigator.userAgent || '';
  if (/ipad|tablet|playbook|silk/i.test(ua)) return 'tablet';
  if (/mobile|iphone|android.*mobile|ipod|blackberry|opera mini|iemobile/i.test(ua)) return 'mobile';
  return ua ? 'desktop' : 'unknown';
}

export function trackFirstPartyEvent(input: {
  event_name: FirstPartyEventName;
  page_path?: string;
  product_ref?: string | null;
  variant_id?: number | null;
  search_term?: string;
  results_count?: number;
  quantity?: number;
  metadata?: Record<string, string>;
}): void {
  if (typeof window === 'undefined') return;
  const sessionId = getAnalyticsSessionId();
  if (!sessionId) return;

  const pagePath = input.page_path || window.location.pathname || '/';
  const dedupeKey = `${input.event_name}|${pagePath}|${input.product_ref || ''}|${input.search_term || ''}`;
  const now = Date.now();
  if ((input.event_name === 'page_view' || input.event_name === 'view_item') && recentKey === dedupeKey && now - recentAt < 1500) {
    return;
  }
  recentKey = dedupeKey;
  recentAt = now;

  let utm_source: string | undefined;
  let utm_medium: string | undefined;
  let utm_campaign: string | undefined;
  try {
    const sp = new URLSearchParams(window.location.search);
    utm_source = sp.get('utm_source')?.slice(0, 100) || undefined;
    utm_medium = sp.get('utm_medium')?.slice(0, 100) || undefined;
    utm_campaign = sp.get('utm_campaign')?.slice(0, 120) || undefined;
  } catch {
    // ignore URL errors
  }

  const body = {
    session_id: sessionId,
    event_uuid: crypto.randomUUID(),
    event_name: input.event_name,
    page_path: pagePath.slice(0, 255),
    ...(input.product_ref ? { product_ref: input.product_ref } : {}),
    ...(input.variant_id ? { variant_id: input.variant_id } : {}),
    ...(input.search_term ? { search_term: input.search_term.slice(0, 120) } : {}),
    ...(input.results_count !== undefined ? { results_count: input.results_count } : {}),
    ...(input.quantity !== undefined ? { quantity: input.quantity } : {}),
    ...(document.referrer ? { referrer: document.referrer.slice(0, 500) } : {}),
    ...(utm_source ? { utm_source } : {}),
    ...(utm_medium ? { utm_medium } : {}),
    ...(utm_campaign ? { utm_campaign } : {}),
    device_category: detectDeviceCategory(),
    ...(input.metadata ? { metadata: input.metadata } : {}),
  };

  void fetch('/api/analytics', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
    keepalive: true,
    cache: 'no-store',
  }).catch(() => undefined);
}

export function trackNavigationStartAndPageView(pathname: string): void {
  if (typeof window === 'undefined') return;
  try {
    const sid = getAnalyticsSessionId();
    if (sid && window.sessionStorage.getItem(SESSION_STARTED_KEY) !== sid) {
      window.sessionStorage.setItem(SESSION_STARTED_KEY, sid);
      trackFirstPartyEvent({ event_name: 'session_start', page_path: pathname });
    }
  } catch {
    // ignore storage errors
  }
  trackFirstPartyEvent({ event_name: 'page_view', page_path: pathname });
  if (isGa4Enabled()) {
    const win = window as unknown as { gtag?: (...args: unknown[]) => void };
    win.gtag?.('event', 'page_view', { page_path: pathname });
  }
}
