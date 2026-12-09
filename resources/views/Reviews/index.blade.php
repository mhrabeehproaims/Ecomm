@extends('layouts.app')

@section('title', 'Product Reviews & Ratings | Vanthara')
@section('page_title', 'Product Reviews')
@section('topbar_kicker', 'Commerce')

@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <x-admin.page-header
                eyebrow="Commerce · Verified Customer Feedback"
                title="Product Reviews & Ratings"
                subtitle="Moderate verified-purchase garment reviews, respond officially on behalf of Vanthara, and monitor fit sentiment."
                :editorial="true"
                :breadcrumbs="[
                    ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                    ['label' => 'Product Reviews'],
                ]">
                @if ($summary['pending'] > 0)
                    <x-slot:actions>
                        <a href="{{ route('admin.reviews.index', ['status' => 'pending']) }}" class="btn btn-primary">
                            <i class="bx bx-time-five me-1" aria-hidden="true"></i> Pending queue ({{ $summary['pending'] }})
                        </a>
                    </x-slot:actions>
                @endif
            </x-admin.page-header>

            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="status">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0 ps-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="alert border-0 shadow-sm mb-4" style="background: rgba(128, 11, 69, 0.05); border-left: 3px solid #800b45 !important;">
                <div class="d-flex align-items-start gap-2">
                    <i class="bx bx-shield-quarter fs-4 text-primary mt-1" aria-hidden="true"></i>
                    <div class="small">
                        <strong>Moderation Policy:</strong> All reviews originate exclusively from delivered customer order items. Administrators may never edit customer ratings/text or reject honest negative feedback or fit critiques. Only hide reviews that violate content safety, contain PII, spam, or are off-topic.
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-xl-3">
                    <div class="card mb-0 h-100">
                        <div class="card-body">
                            <div class="small text-muted">Published Reviews</div>
                            <div class="fs-4 fw-semibold va-tabular">{{ number_format($summary['published']) }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="card mb-0 h-100">
                        <div class="card-body">
                            <div class="small text-muted">Pending Moderation</div>
                            <div class="fs-4 fw-semibold va-tabular text-warning">{{ number_format($summary['pending']) }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="card mb-0 h-100">
                        <div class="card-body">
                            <div class="small text-muted">Hidden / Rejected</div>
                            <div class="fs-4 fw-semibold va-tabular text-muted">{{ number_format($summary['rejected']) }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="card mb-0 h-100">
                        <div class="card-body">
                            <div class="small text-muted">Average Published Rating</div>
                            <div class="fs-4 fw-semibold va-tabular">
                                @if ($summary['average_rating'] !== null)
                                    {{ number_format($summary['average_rating'], 1) }} <span class="text-warning fs-6">★</span>
                                @else
                                    <span class="text-muted fs-6">No published reviews</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('admin.reviews.index') }}" class="row g-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label for="review-search" class="form-label small text-muted mb-1">Search product, SKU, reviewer, or text</label>
                            <input id="review-search" type="search" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="Search...">
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="review-status" class="form-label small text-muted mb-1">Status</label>
                            <select id="review-status" name="status" class="form-select form-select-sm">
                                <option value="all" {{ $filters['status'] === 'all' ? 'selected' : '' }}>All statuses</option>
                                <option value="pending" {{ $filters['status'] === 'pending' ? 'selected' : '' }}>Pending</option>
                                <option value="published" {{ $filters['status'] === 'published' ? 'selected' : '' }}>Published</option>
                                <option value="rejected" {{ $filters['status'] === 'rejected' ? 'selected' : '' }}>Rejected</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="review-rating" class="form-label small text-muted mb-1">Rating</label>
                            <select id="review-rating" name="rating" class="form-select form-select-sm">
                                <option value="">All stars</option>
                                @for ($s = 5; $s >= 1; $s--)
                                    <option value="{{ $s }}" {{ (string) $filters['rating'] === (string) $s ? 'selected' : '' }}>{{ $s }} Star{{ $s > 1 ? 's' : '' }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="review-fit" class="form-label small text-muted mb-1">Fit Feedback</label>
                            <select id="review-fit" name="fit" class="form-select form-select-sm">
                                <option value="">All fits</option>
                                @foreach ($fitLabels as $fitKey => $fitText)
                                    <option value="{{ $fitKey }}" {{ $filters['fit'] === $fitKey ? 'selected' : '' }}>{{ $fitText }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                            <a href="{{ route('admin.reviews.index') }}" class="btn btn-light btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body p-0">
                    @if ($reviews->isEmpty())
                        <div class="p-4">
                            <x-admin.empty-state icon="bx bx-message-square-detail" title="No product reviews match these filters" description="Verified customer reviews appear here once delivered orders are reviewed." />
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Reviewer &amp; Variant</th>
                                        <th>Rating &amp; Review</th>
                                        <th>Status</th>
                                        <th class="text-end">Moderation &amp; Reply</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($reviews as $review)
                                        @php
                                            $snap = is_array($review->orderItem?->variant_snapshot) ? $review->orderItem->variant_snapshot : [];
                                            $variantLabel = implode(' · ', array_filter([$snap['size'] ?? null, $snap['colour'] ?? null, $snap['sku'] ?? null]));
                                            $thumb = $review->product?->primaryImage?->image_path ? asset('storage/' . $review->product->primaryImage->image_path) : null;
                                            $statusBadge = match ($review->moderation_status) {
                                                'published' => ['class' => 'bg-success-subtle text-success', 'label' => 'Published'],
                                                'rejected' => ['class' => 'bg-danger-subtle text-danger', 'label' => 'Rejected'],
                                                default => ['class' => 'bg-warning-subtle text-warning', 'label' => 'Pending'],
                                            };
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    @if ($thumb)
                                                        <img src="{{ $thumb }}" alt="" class="va-thumb" width="40" height="48">
                                                    @endif
                                                    <div>
                                                        <div class="fw-semibold">{{ $review->product?->product_name ?? 'Archived Product' }}</div>
                                                        <div class="small text-muted">{{ $review->product?->style_code ?? '' }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="fw-medium">{{ $review->publicAuthorName() }}</div>
                                                <div class="small text-muted">{{ $variantLabel !== '' ? $variantLabel : 'Legacy / Unspecified' }}</div>
                                                <div class="small text-muted">Submitted {{ $review->created_at?->timezone('Asia/Kolkata')->format('d M Y, H:i') }} IST</div>
                                            </td>
                                            <td style="max-width: 360px;">
                                                <div class="d-flex align-items-center gap-2 mb-1">
                                                    <span class="text-warning fw-semibold" aria-label="{{ $review->rating }} out of 5 stars">
                                                        {{ str_repeat('★', (int) $review->rating) }}{{ str_repeat('☆', max(0, 5 - (int) $review->rating)) }}
                                                    </span>
                                                    @if ($review->verified_purchase)
                                                        <span class="badge bg-info-subtle text-info">Verified Purchase</span>
                                                    @endif
                                                    @if ($review->fit_feedback && isset($fitLabels[$review->fit_feedback]))
                                                        <span class="badge bg-light text-dark">{{ $fitLabels[$review->fit_feedback] }}</span>
                                                    @endif
                                                </div>
                                                @if ($review->title)
                                                    <div class="fw-semibold small mb-1">{{ $review->title }}</div>
                                                @endif
                                                <p class="small mb-1 text-body">{{ $review->comment }}</p>
                                                @if ($review->admin_reply)
                                                    <div class="mt-2 p-2 rounded bg-light small">
                                                        <strong>Vanthara Reply:</strong> {{ $review->admin_reply }}
                                                    </div>
                                                @endif
                                            </td>
                                            <td>
                                                <span class="badge {{ $statusBadge['class'] }}">{{ $statusBadge['label'] }}</span>
                                                @if ($review->moderation_reason)
                                                    <div class="small text-danger mt-1" style="max-width: 180px;">{{ $review->moderation_reason }}</div>
                                                @endif
                                            </td>
                                            <td class="text-end">
                                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                                    @if ($review->moderation_status !== 'published')
                                                        <form method="POST" action="{{ route('admin.reviews.moderate', $review->comment_id) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <input type="hidden" name="decision" value="publish">
                                                            <button type="submit" class="btn btn-success btn-sm">Approve</button>
                                                        </form>
                                                    @endif

                                                    @if ($review->moderation_status !== 'rejected')
                                                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectReviewModal-{{ $review->comment_id }}">
                                                            Reject
                                                        </button>
                                                    @endif

                                                    <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#replyReviewModal-{{ $review->comment_id }}">
                                                        {{ $review->admin_reply ? 'Edit reply' : 'Reply' }}
                                                    </button>

                                                    <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#historyReviewModal-{{ $review->comment_id }}">
                                                        History
                                                    </button>
                                                </div>

                                                {{-- Reject Policy Modal --}}
                                                <div class="modal fade text-start" id="rejectReviewModal-{{ $review->comment_id }}" tabindex="-1" aria-hidden="true">
                                                    <div class="modal-dialog">
                                                        <form method="POST" action="{{ route('admin.reviews.moderate', $review->comment_id) }}" class="modal-content">
                                                            @csrf
                                                            @method('PATCH')
                                                            <input type="hidden" name="decision" value="reject">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Reject &amp; Hide Review</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <p class="small text-muted">Negative ratings cannot be rejected unless a content policy violation occurred.</p>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-semibold">Policy Reason</label>
                                                                    <select name="reason" class="form-select form-select-sm" required>
                                                                        <option value="">Select reason...</option>
                                                                        @foreach ($rejectionReasons as $reasonKey => $reasonText)
                                                                            <option value="{{ $reasonKey }}">{{ $reasonText }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                </div>
                                                                <div>
                                                                    <label class="form-label small fw-semibold">Optional Internal Note</label>
                                                                    <input type="text" name="notes" class="form-control form-control-sm" maxlength="180" placeholder="Context for audit log">
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-danger btn-sm">Confirm Reject</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>

                                                {{-- Admin Reply Modal --}}
                                                <div class="modal fade text-start" id="replyReviewModal-{{ $review->comment_id }}" tabindex="-1" aria-hidden="true">
                                                    <div class="modal-dialog">
                                                        <form method="POST" action="{{ route('admin.reviews.reply', $review->comment_id) }}" class="modal-content">
                                                            @csrf
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Official Vanthara Reply</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <p class="small text-muted mb-2">Replies are displayed beneath published customer reviews without affecting star totals.</p>
                                                                <textarea name="admin_reply" rows="4" maxlength="1000" class="form-control" placeholder="Thank you for your feedback...">{{ $review->admin_reply }}</textarea>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-primary btn-sm">Save Reply</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>

                                                {{-- Moderation History Modal --}}
                                                <div class="modal fade text-start" id="historyReviewModal-{{ $review->comment_id }}" tabindex="-1" aria-hidden="true">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Moderation History</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                @php $events = is_array($review->moderation_history) ? $review->moderation_history : []; @endphp
                                                                @if ($events === [])
                                                                    <p class="small text-muted mb-0">No audit entries recorded yet.</p>
                                                                @else
                                                                    <ul class="list-group list-group-flush small">
                                                                        @foreach ($events as $entry)
                                                                            <li class="list-group-item px-0">
                                                                                <div class="fw-semibold">{{ \Illuminate\Support\Str::headline((string) ($entry['action'] ?? 'event')) }}</div>
                                                                                <div class="text-muted">
                                                                                    Actor: {{ $entry['actor_name'] ?? ($entry['actor_type'] ?? 'system') }}
                                                                                    @if (! empty($entry['at']))
                                                                                        · {{ \Carbon\Carbon::parse($entry['at'])->timezone('Asia/Kolkata')->format('d M Y, H:i') }} IST
                                                                                    @endif
                                                                                </div>
                                                                                @if (! empty($entry['reason']))
                                                                                    <div class="text-danger mt-1">{{ $entry['reason'] }}</div>
                                                                                @endif
                                                                            </li>
                                                                        @endforeach
                                                                    </ul>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @if ($reviews->hasPages())
                    <div class="card-footer">
                        {{ $reviews->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
