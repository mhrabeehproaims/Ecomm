'use client';
import { useState } from 'react';
import { useRouter } from 'next/navigation';
import Link from 'next/link';
import { SlidersHorizontal, X } from 'lucide-react';
import { catalogHref } from '@/lib/catalog';
import { Modal } from './modal';

type FilterProps = {
  current: Record<string, string>;
  categories: string[];
  brands: string[];
  subcategories: string[];
  sizes: string[];
  colours?: string[];
  fabrics?: string[];
  fits?: string[];
  count: number | null;
};

const FILTER_LABELS: Record<string, string> = {
  category: 'Collection',
  brand: 'Brand',
  subcategory: 'Style',
  size: 'Size',
  colour: 'Colour',
  fabric: 'Fabric',
  fit: 'Fit',
  stock: 'Availability',
  min: 'Min ₹',
  max: 'Max ₹',
  collection: 'Edit',
};

function FilterFields({
  current,
  categories,
  brands,
  subcategories,
  sizes,
  colours = [],
  fabrics = [],
  fits = [],
  onApply,
  onReset,
}: Omit<FilterProps, 'count'> & { onApply: (values: Record<string, string>) => void; onReset?: () => void }) {
  return (
    <form
      className="fashion-filters"
      key={JSON.stringify(current)}
      onSubmit={e => {
        e.preventDefault();
        const values = Object.fromEntries(new FormData(e.currentTarget)) as Record<string, string>;
        onApply(values);
      }}
    >
      <fieldset>
        <label>
          Category
          <select name="category" defaultValue={current.category}>
            <option value="">All collections</option>
            {categories.map(value => <option key={value}>{value}</option>)}
          </select>
        </label>
        {brands.length > 0 && (
          <label>
            Brand
            <select name="brand" defaultValue={current.brand}>
              <option value="">All labels</option>
              {brands.map(value => <option key={value}>{value}</option>)}
            </select>
          </label>
        )}
        {subcategories.length > 0 && (
          <label>
            Style
            <select name="subcategory" defaultValue={current.subcategory}>
              <option value="">All styles</option>
              {subcategories.map(value => <option key={value}>{value}</option>)}
            </select>
          </label>
        )}
        {sizes.length > 0 && (
          <label>
            Size
            <select name="size" defaultValue={current.size}>
              <option value="">All sizes</option>
              {sizes.map(value => <option key={value}>{value}</option>)}
            </select>
          </label>
        )}
        {([['colour', 'Colour', colours], ['fabric', 'Fabric', fabrics], ['fit', 'Fit', fits]] as const).map(([key, label, values]) =>
          values.length > 0 && (
            <label key={key}>
              {label}
              <select name={key} defaultValue={current[key]}>
                <option value="">All</option>
                {values.map(value => <option key={value}>{value}</option>)}
              </select>
            </label>
          )
        )}
        <label>
          Availability
          <select name="stock" defaultValue={current.stock}>
            <option value="">All pieces</option>
            <option value="in">In stock</option>
          </select>
        </label>
        <div className="filter-price-fields">
          <label>
            Min price (₹)
            <input type="number" name="min" min="0" step="0.01" defaultValue={current.min || ''} placeholder="Any" />
          </label>
          <label>
            Max price (₹)
            <input type="number" name="max" min="0" step="0.01" defaultValue={current.max || ''} placeholder="Any" />
          </label>
        </div>
      </fieldset>
      <div className="filter-drawer-actions">
        <Link href={catalogHref({ category: current.category || '', keyword: current.keyword || '' })} onClick={onReset}>
          Reset filters
        </Link>
        <button className="button button-primary" type="submit">Apply filters</button>
      </div>
    </form>
  );
}

export function CatalogFilters(props: FilterProps) {
  const { current, count } = props;
  const [open, setOpen] = useState(false);
  const router = useRouter();
  const activeKeys = ['brand', 'subcategory', 'size', 'colour', 'fabric', 'fit', 'stock', 'min', 'max', 'collection'].filter(key => current[key]);

  const applyFilters = (values: Record<string, string>) => {
    router.push(catalogHref({ ...current, ...values, page: '' }));
    setOpen(false);
  };

  return (
    <>
      <div className="catalog-toolbar-wrap">
        <div className="catalog-toolbar">
          <button type="button" className="catalog-filter-trigger" onClick={() => setOpen(true)}>
            <SlidersHorizontal size={16} aria-hidden="true" />
            <span>Filters</span>
            {activeKeys.length > 0 && <span className="filter-active-count" aria-hidden="true">{activeKeys.length}</span>}
          </button>
          <div className="catalog-toolbar-right">
            <span className="catalog-count">{count === null ? 'Unavailable' : `${count} ${count === 1 ? 'piece' : 'pieces'}`}</span>
            <label className="catalog-sort-control">
              <span className="catalog-sort-label">Sort by</span>
              <select aria-label="Sort by" value={current.sort || ''} onChange={e => router.push(catalogHref({ ...current, sort: e.target.value, page: '' }))}>
                <option value="">Newest first</option>
                <option value="price-asc">Price: low to high</option>
                <option value="price-desc">Price: high to low</option>
                <option value="name">Name: A to Z</option>
              </select>
            </label>
          </div>
        </div>
        <p className="catalog-mobile-count">
          {count === null ? 'Availability unavailable' : `${count} ${count === 1 ? 'product' : 'products'}`}
        </p>
      </div>

      {activeKeys.length > 0 && (
        <div className="active-filter-chips" aria-label="Active filters">
          {activeKeys.map(key => (
            <Link
              key={key}
              href={catalogHref({ ...current, [key]: '', page: '' })}
              className="filter-chip"
            >
              <span>{FILTER_LABELS[key] || key}: {key === 'stock' && current[key] === 'in' ? 'In stock' : current[key]}</span>
              <X size={13} aria-hidden="true" />
            </Link>
          ))}
          <Link href={catalogHref({ category: current.category || '', keyword: current.keyword || '' })} className="filter-chip-clear">
            Clear all
          </Link>
        </div>
      )}

      <Modal open={open} onClose={() => setOpen(false)} title="Refine your collection" variant="right">
        <FilterFields {...props} onApply={applyFilters} onReset={() => setOpen(false)} />
      </Modal>
    </>
  );
}

export function CatalogSidebarFilters(props: Omit<FilterProps, 'count'>) {
  const router = useRouter();
  return (
    <aside className="catalog-sidebar-filters" aria-label="Filter collection">
      <div className="catalog-sidebar-head">
        <h2>Refine</h2>
      </div>
      <FilterFields
        {...props}
        onApply={values => router.push(catalogHref({ ...props.current, ...values, page: '' }))}
      />
    </aside>
  );
}
