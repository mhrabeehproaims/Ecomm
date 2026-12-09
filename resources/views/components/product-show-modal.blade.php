    @push('styles')
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">

        <style>
            /* Product Modal Specific Styles */
            .product-modal-dialog {
                max-width: 80vw;
                margin: 2rem auto;
            }

            .product-modal-content {
                border: none;
                border-radius: 20px;
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
                overflow: hidden;
            }

            .product-modal-header {
                background: var(--va-ivory-soft);
                color: var(--va-ink);
                padding: 1.5rem 1.75rem;
                border-bottom: 1px solid var(--va-border);
            }

            .product-modal-title {
                font-weight: 600;
                font-size: 1.35rem;
                display: flex;
                align-items: center;
                gap: 0.65rem;
                color: var(--va-ink);
            }

            .product-modal-title::before {
                content: '\f02d';
                font-family: 'Font Awesome 6 Free';
                font-weight: 700;
                font-size: 1.15rem;
                color: var(--va-burgundy);
            }

            .product-modal-close:hover {
                opacity: 1;
            }

            .product-modal-body {
                padding: 0;
                background: var(--va-ivory);
            }

            .product-details-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 0;
            }

            .product-details-section {
                background: #ffffff;
                padding: 1.75rem;
            }

            .product-details-section.basic-info {
                border-right: 1px solid var(--va-border);
            }

            .product-section-header {
                background: var(--va-rose);
                margin: -1.75rem -1.75rem 1.5rem -1.75rem;
                padding: 1rem 1.5rem;
                color: var(--va-burgundy);
                font-weight: 600;
                font-size: 1rem;
                display: flex;
                align-items: center;
                gap: 0.65rem;
            }

            .product-detail-row {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 0.75rem 0;
                border-bottom: 1px solid var(--va-border);
                transition: background 0.18s ease;
                border-radius: 6px;
                margin-bottom: 0.25rem;
            }

            .product-detail-row:hover {
                background: #fcf7f9;
                padding-left: 0.65rem;
                margin-left: -0.65rem;
                margin-right: -0.65rem;
                padding-right: 0.65rem;
            }

            .product-detail-label {
                font-weight: 600;
                color: var(--va-muted);
                font-size: 0.8rem;
                text-transform: uppercase;
                letter-spacing: 0.06em;
                flex: 0 0 48%;
            }

            .product-detail-value {
                color: var(--va-ink);
                font-size: 14px;
                font-weight: 500;
                text-align: right;
                flex: 1;
                word-wrap: break-word;
            }

            /* Special styling for different value types */
            .product-price-value {
                color: var(--va-sage);
                font-weight: 700;
                font-size: 1.05rem;
            }

            .product-stock-value {
                font-weight: 600;
            }

            .product-stock-low {
                color: var(--va-danger);
            }

            .product-stock-good {
                color: var(--va-sage);
            }

            .product-status-badge {
                padding: 0.3rem 0.85rem;
                border-radius: 999px;
                font-size: 0.75rem;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.05em;
            }

            .product-status-active {
                background: var(--va-sage-soft);
                color: #365744;
            }

            .product-status-inactive {
                background: var(--va-danger-soft);
                color: var(--va-danger);
            }

            .product-tax-section {
                background: var(--va-gold-soft);
                border: 1px solid var(--va-gold-border);
                border-radius: 10px;
                padding: 1.25rem;
                margin: 1rem 0;
            }

            .product-tax-header {
                margin: -1.25rem -1.25rem 1rem -1.25rem;
                padding: 0.85rem 1.25rem;
                background: rgba(181, 154, 104, 0.16);
            }

            .product-modal-footer {
                background: var(--va-ivory-soft);
                padding: 1rem 1.5rem;
                border-top: 1px solid var(--va-border);
                gap: 0.75rem;
            }

            .product-modal-btn {
                padding: 0.55rem 1.35rem;
                border-radius: 8px;
                font-weight: 600;
                font-size: 13px;
                transition: background 0.18s ease, color 0.18s ease;
            }

            .product-modal-btn.secondary {
                background: var(--va-rose);
                border: 1px solid var(--va-rose-border);
                color: var(--va-burgundy);
            }

            .product-modal-btn.primary {
                background: var(--va-burgundy);
                border: 1px solid var(--va-burgundy);
                color: #fff;
            }

            .product-modal-btn:hover {
                transform: none;
                box-shadow: none;
                opacity: 0.92;
            }

            .product-images-section, .description-images-section {
                grid-column: span 2;
                background: var(--va-ivory-soft);
                padding: 1.5rem;
                text-align: center;
                border-top: 1px solid var(--va-border);
            }

            .product-image-card {
                height: 100%;
            }

            .product-image-placeholder {
                min-height: 150px;
                background: #fff;
            }

            /* Icon classes */
            .icon-basic-info::before {
                content: '\f05a';
                font-family: 'Font Awesome 6 Free';
                font-weight: 700;
            }

            .icon-pricing::before {
                content: '\f155';
                font-family: 'Font Awesome 6 Free';
                font-weight: 700;
            }

            .icon-tax-info::before {
                content: '\f571';
                font-family: 'Font Awesome 6 Free';
                font-weight: 700;
            }

            .icon-product-images::before {
                content: '\f03e';
                font-family: 'Font Awesome 6 Free';
                font-weight: 700;
            }

            .imageName {
                font-size: 14px;
                font-weight: 500;
            }

            /* Responsive Design */
            @media (max-width: 768px) {
                .product-details-grid {
                    grid-template-columns: 1fr;
                }

                .product-details-section.basic-info {
                    border-right: none;
                    border-bottom: 3px solid #e9ecef;
                }

                .product-detail-row {
                    flex-direction: column;
                    align-items: flex-start;
                    gap: 0.5rem;
                }

                .product-detail-value {
                    text-align: left;
                }
            }
        </style>
    @endpush

    <!-- Product Modal -->
    <div class="modal fade" id="showProductModal" tabindex="-1" aria-labelledby="ProductModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl product-modal-dialog">
            <div class="modal-content product-modal-content">
                <div class="modal-header product-modal-header">
                    <h5 class="modal-title product-modal-title" id="ProductModalLabel">Product Details</h5>
                    <button type="button" class="btn-close product-modal-close" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body product-modal-body">
                    <div class="product-details-grid">
                        <!-- Basic Information Section -->
                        <div class="product-details-section basic-info">
                            <div class="product-section-header icon-basic-info">
                                Basic Information
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Product Name</span>
                                <span class="product-detail-value" id="product_name"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">HSN Code</span>
                                <span class="product-detail-value" id="hsn_code"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Category</span>
                                <span class="product-detail-value" id="product_category"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Subcategory</span>
                                <span class="product-detail-value" id="sub_category"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Description</span>
                                <span class="product-detail-value" id="product_desc"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Health Benefits</span>
                                <span class="product-detail-value" id="product_health"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Brand</span>
                                <span class="product-detail-value" id="product_brand"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Product Size</span>
                                <span class="product-detail-value" id="product_size"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Weight</span>
                                <span class="product-detail-value" id="product_weight"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Package Type</span>
                                <span class="product-detail-value" id="package_type"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Status</span>
                                <span class="product-detail-value">
                                    <span class="product-status-badge product-status-active" id="product_status"></span>
                                </span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Created On</span>
                                <span class="product-detail-value" id="created_date"></span>
                            </div>
                        </div>

                        <!-- Stock & Pricing Section -->
                        <div class="product-details-section pricing-info">
                            <div class="product-section-header icon-pricing">
                                Stock & Pricing
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Current Stock</span>
                                <span class="product-detail-value product-stock-value product-stock-good"
                                    id="product_stock"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Minimum Stock</span>
                                <span class="product-detail-value product-stock-value" id="product_minStock"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">MRP</span>
                                <span class="product-detail-value product-price-value" id="product_mrp"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Retail Price</span>
                                <span class="product-detail-value product-price-value" id="product_retail"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Wholesale Price</span>
                                <span class="product-detail-value product-price-value" id="product_Wholesale"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">Special Price</span>
                                <span class="product-detail-value product-price-value" id="product_specialPrice"></span>
                            </div>

                            <div class="product-detail-row">
                                <span class="product-detail-label">E-Commerce Default Price</span>
                                <span class="product-detail-value product-price-value" id="product_defaultPrice"></span>
                            </div>

                            <div class="product-tax-section">
                                <div class="product-section-header icon-tax-info product-tax-header">
                                    Tax Information
                                </div>

                                <div class="product-detail-row">
                                    <span class="product-detail-label">Tax Schedule</span>
                                    <span class="product-detail-value" id="tax_schedule"></span>
                                </div>

                                <div class="product-detail-row">
                                    <span class="product-detail-label">Tax Percentage</span>
                                    <span class="product-detail-value" id="tax_percentage"></span>
                                </div>

                                <div class="product-detail-row">
                                    <span class="product-detail-label">IGST</span>
                                    <span class="product-detail-value" id="product_igst"></span>
                                </div>

                                <div class="product-detail-row">
                                    <span class="product-detail-label">CGST</span>
                                    <span class="product-detail-value" id="product_cgst"></span>
                                </div>

                                <div class="product-detail-row">
                                    <span class="product-detail-label">SGST</span>
                                    <span class="product-detail-value" id="product_sgst"></span>
                                </div>
                            </div>
                        </div>

                        <!-- Images Section -->
                        <div class="description-images-section">
                            <div class="product-section-header icon-product-images">
                                Description Images
                            </div>
                            <div class="row description-image-container">
                            </div>
                        </div>

                        <div class="product-images-section">
                            <div class="product-section-header icon-product-images">
                                Product Images
                            </div>
                            <div class="row product-image-container">
                            </div>
                        </div>

                    </div>
                </div>
                <div class="modal-footer product-modal-footer py-3">
                    <button type="button" class="btn btn-outline-secondary px-2" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Close
                    </button>
                </div>
            </div>
        </div>
    </div>
