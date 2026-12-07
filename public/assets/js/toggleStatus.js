$(document).on('change', '.switchStatus', function () {
    let id = $(this).data('id');
    let url = $(this).data('url');
    let $switch = $(this);
    $.ajax({
        method: url.includes('products/') ? 'PATCH' : 'GET',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        url: url,
        dataType: 'json',
        success: function (response) {
            if (response.message == "success") {
                if (response.status == 1) {
                    $switch.prop('checked', true);
                    $("#ecommerceshare-" + id).removeClass('d-none');
                    $("#ecommerceview-" + id).removeClass('d-none');
                } else {
                    $switch.prop('checked', false);
                    $("#ecommerceshare-" + id).addClass('d-none');
                    $("#ecommerceview-" + id).addClass('d-none');
                }
                if (url.includes('products/')) {
                    $switch.siblings('.visually-hidden').text(response.status == 1 ? 'Active' : 'Inactive');
                    const stock = $switch.closest('tr').find('.product-availability');
                    const available = response.status == 1 ? Number(stock.attr('data-sellable')) : 0;
                    const low = stock.attr('data-low') === '1';
                    stock.find('span').text(available);
                    stock.find('small').removeClass('text-danger text-warning text-muted')
                        .addClass(available === 0 ? 'text-danger' : (low ? 'text-warning' : 'text-muted'))
                        .text(available === 0 ? 'Out of stock' : (low ? 'Low stock' : 'In stock'));
                    if ($.fn.dataTable && $.fn.dataTable.isDataTable('#datatable')) {
                        $('#datatable').DataTable().row($switch.closest('tr')).invalidate('dom').draw(false);
                    }
                }
            }
        },
        error: function () {
            alert("Server error, try again.");
            // revert switch back
            $switch.prop('checked', !$switch.prop('checked'));
        }
    });
});
