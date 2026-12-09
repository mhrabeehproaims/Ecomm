'use client';

import Image from 'next/image';
import Link from 'next/link';
import { Suspense, useEffect, useRef, useState } from 'react';
import { usePathname, useSearchParams } from 'next/navigation';
import { ArrowRight, ChevronDown, Menu, Search, UserRound } from 'lucide-react';
import { catalogHref } from '@/lib/catalog';
import { getHeaderNavState } from '@/lib/navigation';
import { BagLink, WishlistLink } from './shopping-state';
import { Modal } from './modal';
import { SearchBox } from './search';

export type NavigationCollection = { name: string; subcategories: string[] };

export function FashionHeader({ collections }: { collections: NavigationCollection[] }) {
  return (
    <Suspense fallback={<FashionHeaderContent collections={collections} search="" />}>
      <FashionHeaderWithQuery collections={collections} />
    </Suspense>
  );
}

function FashionHeaderWithQuery({ collections }: { collections: NavigationCollection[] }) {
  const search = useSearchParams().toString();
  return <FashionHeaderContent collections={collections} search={search} />;
}

function FashionHeaderContent({ collections, search }: { collections: NavigationCollection[]; search: string }) {
  const [panel, setPanel] = useState<'menu' | 'search' | null>(null);
  const [mega, setMega] = useState(false);
  const root = useRef<HTMLElement>(null);
  const pathname = usePathname();
  const close = () => setPanel(null);
  const hasClothingCategory = collections.some(c => c.name.trim().toLowerCase() === 'clothing');
  const topCollections = collections.slice(0, 3);
  const navState = getHeaderNavState(pathname, search, topCollections.map(c => c.name));

  useEffect(() => {
    setPanel(null);
    setMega(false);
  }, [pathname, search]);

  useEffect(() => {
    const dismiss = (event: PointerEvent) => {
      if (!root.current?.contains(event.target as Node)) setMega(false);
    };
    document.addEventListener('pointerdown', dismiss);
    return () => document.removeEventListener('pointerdown', dismiss);
  }, []);

  return <>
    <div className="announcement">
      <span>THE VANTHARA EDIT</span>
      <Link href="/products">A new point of view <ArrowRight size={12} aria-hidden="true" /></Link>
    </div>
    <header
      className="site-header fashion-header"
      ref={root}
      onKeyDown={event => {
        if (event.key === 'Escape' && mega) {
          setMega(false);
          root.current?.querySelector<HTMLButtonElement>('[aria-controls="collections-menu"]')?.focus();
        }
      }}
    >
      <div className="container header-main">
        <button
          className="icon-button mobile-menu-trigger"
          type="button"
          aria-label="Open navigation"
          onClick={() => setPanel('menu')}
        >
          <Menu size={22} strokeWidth={1.6} />
        </button>

        <Link href="/" className="brand" aria-label="Vanthara home">
          <Image src="/vantara-logo.png" alt="Vanthara" width={156} height={50} priority />
        </Link>

        <nav className="fashion-desktop-nav" aria-label="Main navigation">
          <Link
            href="/products?sort=newest"
            className={navState.newArrivals ? 'is-active' : undefined}
            aria-current={navState.newArrivals ? 'page' : undefined}
          >
            New Arrivals
          </Link>
          <button
            type="button"
            className={navState.collections ? 'is-active' : undefined}
            aria-expanded={mega}
            aria-controls="collections-menu"
            aria-current={pathname === '/categories' ? 'page' : undefined}
            onClick={() => setMega(prev => !prev)}
          >
            Collections <ChevronDown size={13} className={mega ? 'is-rotated' : undefined} aria-hidden="true" />
          </button>
          {!hasClothingCategory && (
            <Link
              href="/products"
              className={navState.clothing ? 'is-active' : undefined}
              aria-current={navState.clothing ? 'page' : undefined}
            >
              Clothing
            </Link>
          )}
          {topCollections.map(collection => {
            const active = navState.isCollectionActive(collection.name);
            return (
              <Link
                href={catalogHref({ category: collection.name })}
                key={collection.name}
                className={active ? 'is-active' : undefined}
                aria-current={active ? 'page' : undefined}
              >
                {collection.name}
              </Link>
            );
          })}
          <Link
            href="/about"
            className={navState.about ? 'is-active' : undefined}
            aria-current={navState.about ? 'page' : undefined}
          >
            The Label
          </Link>
          <Link
            href="/contact"
            className={navState.contact ? 'is-active' : undefined}
            aria-current={navState.contact ? 'page' : undefined}
          >
            Contact
          </Link>
        </nav>

        <nav className="header-actions" aria-label="Shopping shortcuts">
          <button
            type="button"
            className="icon-button"
            aria-label="Open search"
            onClick={() => setPanel('search')}
          >
            <Search size={20} strokeWidth={1.6} />
          </button>
          <Link
            href="/account"
            className={navState.accountAction ? 'header-account is-active' : 'header-account'}
            aria-label="Your account"
            aria-current={navState.accountAction ? 'page' : undefined}
          >
            <UserRound size={20} strokeWidth={1.6} />
          </Link>
          <WishlistLink />
          <BagLink />
        </nav>
      </div>

      {mega && (
        <div
          className="fashion-mega"
          id="collections-menu"
          onBlur={event => {
            if (!root.current?.contains(event.relatedTarget)) setMega(false);
          }}
        >
          <div className="container fashion-mega-inner">
            <div className="mega-introduction">
              <p className="eyebrow">Curated Wardrobe</p>
              <h2>Find your<br /><em>point of view.</em></h2>
              <p className="mega-summary">Thoughtfully tailored pieces crafted for everyday ease and occasion dressing.</p>
              <Link
                href="/products"
                className={navState.clothing ? 'text-link is-active' : 'text-link'}
                aria-current={navState.clothing ? 'page' : undefined}
                onClick={() => setMega(false)}
              >
                Shop all pieces <ArrowRight size={15} aria-hidden="true" />
              </Link>
            </div>
            <div className="mega-groups">
              {collections.length ? collections.map(collection => {
                const isCatActive = navState.isCollectionActive(collection.name);
                const isAllActive = navState.isCollectionAllActive(collection.name);
                return (
                  <section key={collection.name} className="mega-group">
                    <h3>
                      <Link
                        href={catalogHref({ category: collection.name })}
                        className={isCatActive ? 'is-active' : undefined}
                        onClick={() => setMega(false)}
                      >
                        {collection.name}
                      </Link>
                    </h3>
                    <ul>
                      <li>
                        <Link
                          href={catalogHref({ category: collection.name })}
                          className={isAllActive ? 'is-active' : undefined}
                          aria-current={isAllActive ? 'page' : undefined}
                          onClick={() => setMega(false)}
                        >
                          View all {collection.name}
                        </Link>
                      </li>
                      {collection.subcategories.map(name => {
                        const isSubActive = navState.isSubcategoryActive(collection.name, name);
                        return (
                          <li key={name}>
                            <Link
                              href={catalogHref({ category: collection.name, subcategory: name })}
                              className={isSubActive ? 'is-active' : undefined}
                              aria-current={isSubActive ? 'page' : undefined}
                              onClick={() => setMega(false)}
                            >
                              {name}
                            </Link>
                          </li>
                        );
                      })}
                    </ul>
                  </section>
                );
              }) : (
                <section className="mega-group">
                  <h3><Link href="/products" onClick={() => setMega(false)}>All Clothing</Link></h3>
                  <ul>
                    <li><Link href="/products?sort=newest" className={navState.newArrivals ? 'is-active' : undefined} aria-current={navState.newArrivals ? 'page' : undefined} onClick={() => setMega(false)}>New Arrivals</Link></li>
                    <li><Link href="/products" className={navState.clothing ? 'is-active' : undefined} aria-current={navState.clothing ? 'page' : undefined} onClick={() => setMega(false)}>Browse Full Catalogue</Link></li>
                  </ul>
                </section>
              )}
            </div>
          </div>
        </div>
      )}
    </header>

    <Modal open={panel === 'menu'} onClose={close} title="Explore Vanthara" variant="left">
      <nav className="mobile-drawer-links" aria-label="Mobile collections">
        <Link
          href="/products?sort=newest"
          className={navState.newArrivals ? 'is-active' : undefined}
          aria-current={navState.newArrivals ? 'page' : undefined}
          onClick={close}
        >
          New Arrivals <ArrowRight size={18} aria-hidden="true" />
        </Link>
        <Link
          href="/products"
          className={navState.clothing ? 'is-active' : undefined}
          aria-current={navState.clothing ? 'page' : undefined}
          onClick={close}
        >
          Shop All Clothing
        </Link>
        <Link
          href="/categories"
          className={navState.path === '/categories' ? 'is-active' : undefined}
          aria-current={navState.path === '/categories' ? 'page' : undefined}
          onClick={close}
        >
          Collections
        </Link>
        {collections.map(collection => {
          const isCatActive = navState.isCollectionActive(collection.name);
          const isAllActive = navState.isCollectionAllActive(collection.name);
          return (
            <details key={collection.name} open={isCatActive || undefined}>
              <summary className={isCatActive ? 'is-active' : undefined}>{collection.name}</summary>
              <Link
                href={catalogHref({ category: collection.name })}
                className={isAllActive ? 'is-active' : undefined}
                aria-current={isAllActive ? 'page' : undefined}
                onClick={close}
              >
                View all {collection.name}
              </Link>
              {collection.subcategories.map(name => {
                const isSubActive = navState.isSubcategoryActive(collection.name, name);
                return (
                  <Link
                    key={name}
                    href={catalogHref({ category: collection.name, subcategory: name })}
                    className={isSubActive ? 'is-active' : undefined}
                    aria-current={isSubActive ? 'page' : undefined}
                    onClick={close}
                  >
                    {name}
                  </Link>
                );
              })}
            </details>
          );
        })}
        <div className="drawer-secondary">
          <Link href="/about" className={navState.about ? 'is-active' : undefined} aria-current={navState.about ? 'page' : undefined} onClick={close}>The Label</Link>
          <Link href="/contact" className={navState.contact ? 'is-active' : undefined} aria-current={navState.contact ? 'page' : undefined} onClick={close}>Contact Us</Link>
          <Link href="/account" className={navState.account ? 'is-active' : undefined} aria-current={navState.account ? 'page' : undefined} onClick={close}>My Account</Link>
          <Link href="/orders" className={navState.orders ? 'is-active' : undefined} aria-current={navState.orders ? 'page' : undefined} onClick={close}>My Orders</Link>
          <Link href="/returns" className={navState.returns ? 'is-active' : undefined} aria-current={navState.returns ? 'page' : undefined} onClick={close}>Returns &amp; Exchanges</Link>
          <Link href="/wholesale-enquiry" className={navState.wholesale ? 'is-active' : undefined} aria-current={navState.wholesale ? 'page' : undefined} onClick={close}>Wholesale Enquiries</Link>
        </div>
      </nav>
    </Modal>

    <Modal open={panel === 'search'} onClose={close} title="Search the collection" variant="search">
      <SearchBox autoFocus onNavigate={close} />
    </Modal>
  </>;
}
