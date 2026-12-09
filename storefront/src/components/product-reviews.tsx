'use client';

import { useEffect, useState } from 'react';
import { CheckCircle2, MessageSquareText } from 'lucide-react';
import type { PublicReview, RatingSummary } from '@/lib/contracts';
import { StarRatingDisplay } from './review-stars';

type ReviewsResponse = {
  summary: RatingSummary;
  reviews: PublicReview[];
  pagination: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
};

export function ProductReviews({
  productId,
  initialSummary,
  initialReviews,
}: {
  productId: string;
  initialSummary?: RatingSummary;
  initialReviews?: PublicReview[];
}) {
  const [summary, setSummary] = useState<RatingSummary>(
    initialSummary ?? { average_rating: null, review_count: 0, distribution: { '5': 0, '4': 0, '3': 0, '2': 0, '1': 0 }, fit_breakdown: { runs_small: 0, true_to_size: 0, runs_large: 0, total: 0 } }
  );
  const [reviews, setReviews] = useState<PublicReview[]>(initialReviews ?? []);
  const [sort, setSort] = useState<'recent' | 'highest' | 'lowest'>('recent');
  const [ratingFilter, setRatingFilter] = useState<number | null>(null);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(
    initialSummary && initialSummary.review_count > 6 ? Math.ceil(initialSummary.review_count / 6) : 1
  );
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [touchedQuery, setTouchedQuery] = useState(false);

  useEffect(() => {
    if (!touchedQuery) return;
    const controller = new AbortController();
    setLoading(true);
    setError('');

    const params = new URLSearchParams({ id: productId, sort, page: String(page) });
    if (ratingFilter !== null) {
      params.set('rating', String(ratingFilter));
    }

    void (async () => {
      try {
        const res = await fetch(`/api/reviews?${params}`, { cache: 'no-store', signal: controller.signal });
        if (!res.ok) throw new Error('Unable to load reviews.');
        const data = (await res.json()) as ReviewsResponse;
        setSummary(data.summary);
        setReviews(data.reviews);
        setLastPage(data.pagination.last_page);
      } catch (e) {
        if (!controller.signal.aborted) {
          setError(e instanceof Error ? e.message : 'Unable to load reviews right now.');
        }
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    })();

    return () => controller.abort();
  }, [productId, sort, ratingFilter, page, touchedQuery]);

  const count = summary.review_count;
  const dist = summary.distribution ?? { '5': 0, '4': 0, '3': 0, '2': 0, '1': 0 };
  const fit = summary.fit_breakdown ?? { runs_small: 0, true_to_size: 0, runs_large: 0, total: 0 };

  function changeSort(nextSort: 'recent' | 'highest' | 'lowest') {
    setSort(nextSort);
    setPage(1);
    setTouchedQuery(true);
  }

  function toggleStarFilter(star: number | null) {
    setRatingFilter(prev => (prev === star ? null : star));
    setPage(1);
    setTouchedQuery(true);
  }

  function changePage(nextPage: number) {
    setPage(nextPage);
    setTouchedQuery(true);
  }

  return (
    <section className="reviews-section section" aria-labelledby="customer-reviews-heading">
      <div className="reviews-header">
        <div>
          <p className="eyebrow">Verified feedback</p>
          <h2 id="customer-reviews-heading">Customer Reviews</h2>
        </div>

        {count > 0 && (
          <div className="reviews-controls">
            <label className="reviews-sort-label">
              <span>Sort</span>
              <select
                aria-label="Sort reviews"
                value={sort}
                onChange={e => changeSort(e.target.value as 'recent' | 'highest' | 'lowest')}
              >
                <option value="recent">Most recent</option>
                <option value="highest">Highest rating</option>
                <option value="lowest">Lowest rating</option>
              </select>
            </label>
          </div>
        )}
      </div>

      {count === 0 ? (
        <div className="reviews-empty">
          <MessageSquareText size={26} strokeWidth={1.3} aria-hidden="true" />
          <h3>No verified reviews yet</h3>
          <p>Only customers who have purchased and received this piece can leave a verified review.</p>
        </div>
      ) : (
        <div className="reviews-layout">
          <aside className="reviews-summary-card">
            <div className="reviews-score-block">
              <strong className="reviews-avg">{summary.average_rating?.toFixed(1)}</strong>
              <div>
                <StarRatingDisplay rating={summary.average_rating ?? 0} />
                <p>Based on {count} verified {count === 1 ? 'review' : 'reviews'}</p>
              </div>
            </div>

            <div className="rating-distribution" role="group" aria-label="Filter reviews by star rating">
              {[5, 4, 3, 2, 1].map(star => {
                const n = dist[String(star)] ?? 0;
                const pct = count > 0 ? Math.round((n / count) * 100) : 0;
                const active = ratingFilter === star;
                return (
                  <button
                    key={star}
                    type="button"
                    aria-pressed={active}
                    className={`dist-row ${active ? 'is-active' : ''}`}
                    onClick={() => toggleStarFilter(star)}
                  >
                    <span>{star} ★</span>
                    <span className="dist-bar" aria-hidden="true">
                      <span style={{ width: `${pct}%` }} />
                    </span>
                    <span className="dist-count">{n}</span>
                  </button>
                );
              })}
              {ratingFilter !== null && (
                <button type="button" className="text-link dist-clear" onClick={() => toggleStarFilter(null)}>
                  Clear {ratingFilter}-star filter
                </button>
              )}
            </div>

            {fit.total > 0 && (
              <div className="fit-summary">
                <p className="review-field-label">Customer Fit Feedback</p>
                <dl className="fit-breakdown-list">
                  <div><dt>Runs small</dt><dd>{fit.runs_small}</dd></div>
                  <div><dt>True to size</dt><dd>{fit.true_to_size}</dd></div>
                  <div><dt>Runs large</dt><dd>{fit.runs_large}</dd></div>
                </dl>
              </div>
            )}
          </aside>

          <div className="reviews-list-col">
            {error && <p className="form-error" role="alert">{error}</p>}
            {loading ? (
              <p className="customer-loading" role="status">Updating reviews…</p>
            ) : reviews.length === 0 ? (
              <div className="reviews-empty">
                <p>No published reviews match the selected {ratingFilter}-star filter.</p>
                <button type="button" className="text-link" onClick={() => toggleStarFilter(null)}>Show all ratings</button>
              </div>
            ) : (
              <div className="reviews-list">
                {reviews.map(review => {
                  const dateLabel = review.published_at
                    ? new Date(review.published_at).toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' })
                    : '';
                  const optionBits = [
                    review.purchased_size ? `Size ${review.purchased_size}` : null,
                    review.purchased_colour ? `Colour ${review.purchased_colour}` : null,
                  ].filter(Boolean);

                  return (
                    <article className="review-card" key={review.review_id}>
                      <div className="review-card-top">
                        <div className="review-card-stars">
                          <StarRatingDisplay rating={review.rating} />
                          {review.verified_purchase && (
                            <span className="verified-pill"><CheckCircle2 size={13} aria-hidden="true" /> Verified Purchase</span>
                          )}
                        </div>
                        {dateLabel && <time dateTime={review.published_at || undefined}>{dateLabel}</time>}
                      </div>

                      {review.title && <h3 className="review-card-title">{review.title}</h3>}
                      <p className="review-card-body">{review.comment}</p>

                      <div className="review-card-meta">
                        <span className="review-author">{review.author_name}</span>
                        {optionBits.length > 0 && <span className="review-variant-pill">{optionBits.join(' · ')}</span>}
                        {review.fit_label && <span className="review-fit-pill">Fit: {review.fit_label}</span>}
                      </div>

                      {review.admin_reply && (
                        <div className="review-admin-reply">
                          <strong>Vanthara Atelier Reply</strong>
                          <p>{review.admin_reply}</p>
                        </div>
                      )}
                    </article>
                  );
                })}
              </div>
            )}

            {lastPage > 1 && (
              <nav className="pagination" aria-label="Review pages">
                <button type="button" className="button button-outline" disabled={page <= 1 || loading} onClick={() => changePage(page - 1)}>Previous</button>
                <span aria-current="page">Page {page} of {lastPage}</span>
                <button type="button" className="button button-outline" disabled={page >= lastPage || loading} onClick={() => changePage(page + 1)}>Next</button>
              </nav>
            )}
          </div>
        </div>
      )}
    </section>
  );
}
