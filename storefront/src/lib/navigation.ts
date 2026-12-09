export type OrderStatusTone = 'info' | 'warning' | 'purple' | 'success' | 'danger' | 'neutral';

export type AccountNavState = {
  account: boolean;
  wishlist: boolean;
  bag: boolean;
  orders: boolean;
};

export function normalizePath(pathname: string | null | undefined): string {
  if (!pathname || pathname === '/') {
    return '/';
  }
  const trimmed = pathname.replace(/\/+$/, '');
  return trimmed || '/';
}

export function getAccountNavState(pathname: string | null | undefined): AccountNavState {
  const path = normalizePath(pathname);
  return {
    account: path === '/account',
    wishlist: path === '/wishlist',
    bag: path === '/cart',
    orders: path === '/orders' || path.startsWith('/orders/'),
  };
}

export function getOrderStatusTone(status: string | null | undefined): OrderStatusTone {
  const key = (status ?? '').trim().toLowerCase();
  if (key === 'ordered' || key === 'confirmed') {
    return 'info';
  }
  if (key === 'processing' || key === 'returned' || key === 'return_requested' || key === 'requested' || key === 'refunded' || key === 'replaced' || key === 'accepted' || key === 'picked_up' || key === 'collected') {
    return 'warning';
  }
  if (key === 'shipped' || key === 'despatched' || key === 'ontransist' || key === 'ontransit' || key === 'out_for_delivery' || key === 'reissued') {
    return 'purple';
  }
  if (key === 'delivered') {
    return 'success';
  }
  if (key === 'rejected' || key === 'failed') {
    return 'danger';
  }
  if (key === 'cancelled' || key === 'canceled' || key === 'expired') {
    return 'neutral';
  }
  return 'neutral';
}

export function getHeaderNavState(
  pathname: string | null | undefined,
  search: string,
  topCollectionNames: string[],
) {
  const path = normalizePath(pathname);
  const params = new URLSearchParams(search.startsWith('?') ? search.slice(1) : search);
  const categoryParam = params.get('category')?.trim() ?? '';
  const subcategoryParam = params.get('subcategory')?.trim() ?? '';
  const sortParam = params.get('sort')?.trim() ?? '';

  let pathCategory = '';
  if (path.startsWith('/categories/')) {
    const raw = path.slice('/categories/'.length);
    try {
      pathCategory = decodeURIComponent(raw).trim();
    } catch {
      pathCategory = raw.trim();
    }
  }

  const activeCategory = categoryParam || pathCategory;
  const isProductsBase = path === '/products';
  const newArrivals = isProductsBase && sortParam === 'newest' && !activeCategory && !subcategoryParam;
  const clothing = isProductsBase && !activeCategory && !subcategoryParam && sortParam !== 'newest';
  const topMatchesActive = Boolean(
    activeCategory && topCollectionNames.some(name => name.toLowerCase() === activeCategory.toLowerCase()),
  );
  const collections = path === '/categories' || (Boolean(activeCategory) && !topMatchesActive);

  return {
    path,
    activeCategory,
    activeSubcategory: subcategoryParam,
    newArrivals,
    clothing,
    collections,
    about: path === '/about',
    contact: path === '/contact',
    account: path === '/account',
    orders: path === '/orders' || path.startsWith('/orders/'),
    returns: path === '/returns',
    wholesale: path === '/wholesale-enquiry',
    accountAction: path === '/account' || path === '/orders' || path.startsWith('/orders/'),
    isCollectionActive: (name: string) => Boolean(activeCategory && activeCategory.toLowerCase() === name.toLowerCase()),
    isCollectionAllActive: (name: string) => Boolean(activeCategory && activeCategory.toLowerCase() === name.toLowerCase() && !subcategoryParam),
    isSubcategoryActive: (category: string, subcategory: string) =>
      Boolean(
        activeCategory &&
          subcategoryParam &&
          activeCategory.toLowerCase() === category.toLowerCase() &&
          subcategoryParam.toLowerCase() === subcategory.toLowerCase(),
      ),
  };
}
