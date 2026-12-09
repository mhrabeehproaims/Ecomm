import { NextRequest, NextResponse } from 'next/server';
import { z } from 'zod';
import { apiOrigin } from '@/lib/config';
import { publicReviewSchema, ratingSummarySchema } from '@/lib/contracts';

const responseSchema = z.object({
  status: z.literal('success'),
  summary: ratingSummarySchema,
  reviews: z.array(publicReviewSchema),
  pagination: z.object({
    current_page: z.number().int().positive(),
    last_page: z.number().int().positive(),
    per_page: z.number().int().positive(),
    total: z.number().int().nonnegative(),
  }),
});

export async function GET(request: NextRequest) {
  const id = request.nextUrl.searchParams.get('id');
  const headers = { 'Cache-Control': 'no-store' };
  if (!id || id.length < 20 || id.length > 4096) {
    return NextResponse.json({ message: 'Product not found.' }, { status: 404, headers });
  }

  const sort = request.nextUrl.searchParams.get('sort') || 'recent';
  const rating = request.nextUrl.searchParams.get('rating') || '';
  const page = request.nextUrl.searchParams.get('page') || '1';
  const query = new URLSearchParams({ sort, page, per_page: '6' });
  if (/^[1-5]$/.test(rating)) {
    query.set('rating', rating);
  }

  try {
    const res = await fetch(`${apiOrigin}/api/products/${encodeURIComponent(id)}/reviews?${query}`, {
      headers: { Accept: 'application/json' },
      cache: 'no-store',
      signal: AbortSignal.timeout(6_000),
    });
    if (!res.ok) {
      return NextResponse.json({ message: 'Reviews unavailable.' }, { status: res.status === 404 ? 404 : 503, headers });
    }
    const parsed = responseSchema.safeParse(await res.json());
    if (!parsed.success) {
      return NextResponse.json({ message: 'Unexpected reviews payload.' }, { status: 502, headers });
    }

    return NextResponse.json(parsed.data, { headers });
  } catch {
    return NextResponse.json({ message: 'Reviews unavailable.' }, { status: 503, headers });
  }
}
