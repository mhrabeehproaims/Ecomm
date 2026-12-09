import { NextRequest, NextResponse } from 'next/server';
import { z } from 'zod';
import { apiOrigin, siteOrigin } from '@/lib/config';
import { customerOriginAllowed } from '@/lib/customer-origin';
import { tokenFromCookie } from '@/lib/customer-server';

const allowedEvents = [
  'session_start',
  'page_view',
  'view_item',
  'search',
  'search_no_results',
  'add_to_cart',
  'remove_from_cart',
  'begin_checkout',
] as const;

const eventSchema = z.object({
  session_id: z.string().min(12).max(64).regex(/^[A-Za-z0-9_-]+$/),
  event_uuid: z.string().min(12).max(64).regex(/^[A-Za-z0-9_-]+$/).optional(),
  event_name: z.enum(allowedEvents),
  page_path: z.string().max(255).optional(),
  product_ref: z.string().max(4096).optional(),
  variant_id: z.number().int().positive().optional(),
  search_term: z.string().max(120).optional(),
  results_count: z.number().int().nonnegative().max(100000).optional(),
  quantity: z.number().int().positive().max(999).optional(),
  referrer: z.string().max(500).optional(),
  utm_source: z.string().max(100).optional(),
  utm_medium: z.string().max(100).optional(),
  utm_campaign: z.string().max(120).optional(),
  device_category: z.enum(['mobile', 'tablet', 'desktop', 'unknown']).optional(),
  metadata: z.record(z.string(), z.string().max(80)).optional(),
});

export async function POST(request: NextRequest) {
  if (!customerOriginAllowed(request.headers.get('origin'), siteOrigin, process.env.NODE_ENV === 'development')) {
    return NextResponse.json({ status: false }, { status: 403 });
  }

  const raw = await request.text();
  if (raw.length > 8_192) {
    return NextResponse.json({ status: false }, { status: 413 });
  }

  let body: unknown;
  try {
    body = JSON.parse(raw);
  } catch {
    return NextResponse.json({ status: false }, { status: 400 });
  }

  const parsed = eventSchema.safeParse(body);
  if (!parsed.success) {
    return NextResponse.json({ status: false }, { status: 422 });
  }

  try {
    const token = await tokenFromCookie();
    const headers: Record<string, string> = {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    };
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }
    const ua = request.headers.get('user-agent');
    if (ua) {
      headers['User-Agent'] = ua.slice(0, 300);
    }

    await fetch(`${apiOrigin}/api/analytics/events`, {
      method: 'POST',
      headers,
      body: JSON.stringify(parsed.data),
      cache: 'no-store',
      signal: AbortSignal.timeout(3_000),
    });
  } catch {
    // Storefront browsing must remain unaffected if analytics collector is briefly unreachable.
  }

  return NextResponse.json({ status: true }, { status: 202, headers: { 'Cache-Control': 'no-store' } });
}
