'use client';

import { useEffect, useState } from 'react';
import { CheckCircle2, Star } from 'lucide-react';
import type { RatingSummary } from '@/lib/contracts';
import type { CustomerReview, OrderItem } from '@/lib/customer-contracts';
import { customerApi, CustomerClientError } from '@/lib/customer-client';
import { mediaUrl } from '@/lib/media';
import { Media } from './media';
import { Modal } from './modal';

export const FIT_OPTIONS: Array<{ value: 'runs_small' | 'true_to_size' | 'runs_large'; label: string }> = [
  { value: 'runs_small', label: 'Runs small' },
  { value: 'true_to_size', label: 'True to size' },
  { value: 'runs_large', label: 'Runs large' },
];

export function RatingBadge({ summary, compact = false }: { summary?: RatingSummary | null; compact?: boolean }) {
  if (!summary || summary.review_count <= 0 || summary.average_rating === null) {
    return null;
  }

  return (
    <span className={`rating-badge ${compact ? 'rating-badge--compact' : ''}`} aria-label={`Rated ${summary.average_rating.toFixed(1)} out of 5 across ${summary.review_count} verified ${summary.review_count === 1 ? 'review' : 'reviews'}`}>
      <Star size={14} fill="currentColor" strokeWidth={1.5} aria-hidden="true" />
      <strong>{summary.average_rating.toFixed(1)}</strong>
      <span>({summary.review_count})</span>
    </span>
  );
}

export function StarRatingDisplay({ rating }: { rating: number }) {
  const rounded = Math.max(0, Math.min(5, Math.round(rating)));
  return (
    <span className="star-row" aria-label={`${rounded} out of 5 stars`}>
      {[1, 2, 3, 4, 5].map(n => (
        <Star
          key={n}
          size={15}
          fill={n <= rounded ? 'currentColor' : 'none'}
          strokeWidth={1.6}
          className={n <= rounded ? 'star-filled' : 'star-empty'}
          aria-hidden="true"
        />
      ))}
    </span>
  );
}

type ReviewModalProps = {
  open: boolean;
  onClose: () => void;
  item: OrderItem;
  imageOrigin?: string;
  existing?: CustomerReview | null;
  onSaved: (review: CustomerReview, message: string) => Promise<void> | void;
};

export function ReviewModal({ open, onClose, item, imageOrigin = '', existing = null, onSaved }: ReviewModalProps) {
  const [rating, setRating] = useState<number>(existing?.rating ?? 0);
  const [title, setTitle] = useState<string>(existing?.title ?? '');
  const [comment, setComment] = useState<string>(existing?.comment ?? '');
  const [fitFeedback, setFitFeedback] = useState<'runs_small' | 'true_to_size' | 'runs_large' | null>(existing?.fit_feedback ?? null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [successNote, setSuccessNote] = useState('');

  useEffect(() => {
    if (!open) return;
    setRating(existing?.rating ?? 0);
    setTitle(existing?.title ?? '');
    setComment(existing?.comment ?? '');
    setFitFeedback(existing?.fit_feedback ?? null);
    setError('');
    setFieldErrors({});
    setSuccessNote('');
  }, [open, existing, item.order_item_id]);

  function onStarKeyDown(event: React.KeyboardEvent, value: number) {
    if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
      event.preventDefault();
      setRating(Math.min(5, (value || 1) + 1));
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
      event.preventDefault();
      setRating(Math.max(1, (value || 1) - 1));
    }
  }

  async function submitReview(event: React.FormEvent) {
    event.preventDefault();
    if (busy) return;
    const clientErrors: Record<string, string[]> = {};
    if (rating < 1 || rating > 5) clientErrors.rating = ['Please select a rating from 1 to 5 stars.'];
    if (!comment.trim()) clientErrors.comment = ['Please share a written review before submitting.'];
    if (Object.keys(clientErrors).length > 0) {
      setFieldErrors(clientErrors);
      setError('Please review the highlighted fields.');
      return;
    }

    setBusy(true);
    setError('');
    setFieldErrors({});
    try {
      const result = existing
        ? await customerApi<{ review: CustomerReview; message: string }>('review-update', {
          review_id: existing.review_id,
          rating,
          title: title.trim() || undefined,
          comment: comment.trim(),
          fit_feedback: fitFeedback,
        })
        : await customerApi<{ review: CustomerReview; message: string }>('review-submit', {
          order_item_id: item.order_item_id,
          product_id: item.product_id,
          variant_id: item.variant_id ?? undefined,
          rating,
          title: title.trim() || undefined,
          comment: comment.trim(),
          fit_feedback: fitFeedback,
        });
      setSuccessNote(result.message);
      await onSaved(result.review, result.message);
    } catch (e) {
      if (e instanceof CustomerClientError) {
        setError(e.message);
        setFieldErrors(e.errors || {});
      } else {
        setError(e instanceof Error ? e.message : 'Unable to submit your review right now.');
      }
    } finally {
      setBusy(false);
    }
  }

  const variantMeta = [item.size, item.colour, item.sku].filter(Boolean).join(' / ');
  const thumb = mediaUrl(imageOrigin, item.primary_image);

  return (
    <Modal open={open} onClose={onClose} title={existing ? 'Edit your review' : 'Write a review'} variant="center">
      <div className="review-modal-body">
        <div className="review-product-summary">
          {thumb && <Media src={thumb} alt={item.product_name} sizes="64px" />}
          <div>
            <strong>{item.product_name}</strong>
            {variantMeta && <p className="variant-identity">{variantMeta}</p>}
            <p className="verified-pill"><CheckCircle2 size={14} aria-hidden="true" /> Verified purchase · Qty {item.quantity}</p>
          </div>
        </div>

        <form className="customer-form review-form" onSubmit={e => void submitReview(e)} noValidate>
          <fieldset disabled={busy || Boolean(successNote)}>
            <div className="review-field">
              <span id="review-star-label" className="review-field-label">Overall Rating *</span>
              <div className="star-picker" role="radiogroup" aria-labelledby="review-star-label">
                {[1, 2, 3, 4, 5].map(starValue => (
                  <button
                    key={starValue}
                    type="button"
                    role="radio"
                    aria-checked={rating === starValue}
                    aria-label={`${starValue} out of 5 stars`}
                    className={`star-picker-btn ${starValue <= rating ? 'is-selected' : ''}`}
                    onClick={() => { setRating(starValue); setFieldErrors(prev => ({ ...prev, rating: [] })); }}
                    onKeyDown={e => onStarKeyDown(e, starValue)}
                  >
                    <Star size={24} fill={starValue <= rating ? 'currentColor' : 'none'} strokeWidth={1.6} aria-hidden="true" />
                  </button>
                ))}
              </div>
              {fieldErrors.rating?.[0] && <p className="form-error" role="alert">{fieldErrors.rating[0]}</p>}
            </div>

            <div className="review-field">
              <span className="review-field-label">How did it fit? (optional)</span>
              <div className="fit-pills" role="group" aria-label="Fit feedback">
                {FIT_OPTIONS.map(opt => (
                  <button
                    key={opt.value}
                    type="button"
                    aria-pressed={fitFeedback === opt.value}
                    className={`fit-pill ${fitFeedback === opt.value ? 'is-active' : ''}`}
                    onClick={() => setFitFeedback(prev => prev === opt.value ? null : opt.value)}
                  >
                    {opt.label}
                  </button>
                ))}
              </div>
            </div>

            <label>
              Headline (optional)
              <input
                name="title"
                value={title}
                maxLength={120}
                placeholder="Summarize your impression (e.g. Crisp linen drape)"
                onChange={e => setTitle(e.target.value)}
              />
              <span className="char-counter">{title.length} / 120</span>
            </label>

            <label>
              Your Review *
              <textarea
                name="comment"
                value={comment}
                rows={4}
                required
                maxLength={2000}
                placeholder="Share details about the fabric, tailoring, colour, and comfort."
                onChange={e => { setComment(e.target.value); if (fieldErrors.comment?.length) setFieldErrors(prev => ({ ...prev, comment: [] })); }}
              />
              <span className="char-counter">{comment.trim().length} / 2000 characters</span>
              {fieldErrors.comment?.[0] && <span className="form-error" role="alert">{fieldErrors.comment[0]}</span>}
            </label>

            {error && <p className="form-error" role="alert">{error}</p>}
            {successNote && <p className="form-success" role="status">{successNote}</p>}
          </fieldset>

          <div className="review-modal-actions">
            <button type="button" className="button button-outline" onClick={onClose} disabled={busy}>{successNote ? 'Close' : 'Cancel'}</button>
            {!successNote && (
              <button type="submit" className="button button-primary" disabled={busy} aria-busy={busy}>
                {busy ? 'Submitting…' : existing ? 'Save Changes' : 'Submit Review'}
              </button>
            )}
          </div>
        </form>
      </div>
    </Modal>
  );
}
