'use client';

import { useEffect, useRef } from 'react';
import { usePathname } from 'next/navigation';
import {
  emitGa4Ecommerce,
  ensureGa4Initialized,
  trackFirstPartyEvent,
  trackNavigationStartAndPageView,
  type Ga4Item,
} from '@/lib/analytics';

export function StorefrontAnalyticsTracker() {
  const pathname = usePathname() || '/';
  const lastTrackedPath = useRef<string>('');

  useEffect(() => {
    ensureGa4Initialized();
    if (lastTrackedPath.current === pathname) return;
    lastTrackedPath.current = pathname;
    trackNavigationStartAndPageView(pathname);
  }, [pathname]);

  return null;
}

export function SearchAnalyticsBeacon({ keyword, count }: { keyword: string; count: number }) {
  const sent = useRef<string>('');

  useEffect(() => {
    const clean = keyword.trim();
    if (!clean) return;
    const sig = `${clean}|${count}`;
    if (sent.current === sig) return;
    sent.current = sig;
    trackFirstPartyEvent({
      event_name: count === 0 ? 'search_no_results' : 'search',
      search_term: clean,
      results_count: count,
    });
  }, [keyword, count]);

  return null;
}

export function ListViewAnalyticsBeacon({ listName, items }: { listName: string; items: Ga4Item[] }) {
  const sent = useRef<string>('');

  useEffect(() => {
    const sig = `${listName}|${items.length}`;
    if (!items.length || sent.current === sig) return;
    sent.current = sig;
    emitGa4Ecommerce({
      event: 'view_item_list',
      item_list_name: listName,
      items: items.slice(0, 12),
    });
  }, [listName, items]);

  return null;
}
