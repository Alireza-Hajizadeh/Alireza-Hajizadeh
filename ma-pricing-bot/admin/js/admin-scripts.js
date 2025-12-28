jQuery(document).ready(function($) {
    function addCompetitorRow(tableBody, name) {
        tableBody.append(
            '<tr>' +
                '<td><input type="url" name="' + name + '[]" style="width:100%" /></td>' +
                '<td><a href="#" class="button button-secondary remove-row">حذف</a></td>' +
            '</tr>'
        );
    }

    // Simple Product
    $('#mns-competitors-table-body').on('click', '.remove-row', function(e) {
        e.preventDefault();
        $(this).closest('tr').remove();
    });
    $('#add-competitor-row').on('click', function(e) {
        e.preventDefault();
        addCompetitorRow($('#mns-competitors-table-body'), '_mns_competitor_links');
    });

    // Variable Products (using event delegation)
    $('#variable_product_options').on('click', '.remove-variation-row', function(e){
        e.preventDefault();
        $(this).closest('tr').remove();
    });
    $('#variable_product_options').on('click', '.add-variation-row', function(e){
        e.preventDefault();
        addCompetitorRow(
            $(this).closest('.mns-variation-wrapper').find('.mns-variation-competitors-table-body'),
            $(this).data('name')
        );
    });
});
