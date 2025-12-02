(function($){
    $(function(){
        // Color pickers
        if ($.fn.wpColorPicker) {
            $('.dsi-color-field').wpColorPicker();
        }

        // Case buttons
        $(document).on('click', '.dsi-case-buttons button', function(e){
            e.preventDefault();
            var mode = $(this).data('case');
            var $wrap = $(this).closest('.dsi-case-buttons');
            var targetSelector = $wrap.data('target');
            if (!targetSelector) {
                return;
            }
            var $input = $(targetSelector);
            if (!$input.length) {
                return;
            }

            $input.val(mode);
            $wrap.find('button').removeClass('button-primary');
            $(this).addClass('button-primary');
        });

        // Term selects (categories/tags) with AJAX search
        var select2fn = $.fn.selectWoo || $.fn.select2;
        if (select2fn) {
            $('.dsi-term-select').each(function(){
                var $select = $(this);
                var taxonomy = $select.data('taxonomy') || 'product_cat';
                var placeholder = $select.data('placeholder') || '';

                select2fn.call($select, {
                    width: '100%',
                    placeholder: placeholder,
                    allowClear: true,
                    ajax: {
                        url: (typeof DSI_CPB !== 'undefined') ? DSI_CPB.ajax_url : ajaxurl,
                        dataType: 'json',
                        delay: 250,
                        data: function(params){
                            return {
                                action: 'dsi_cpb_search_terms',
                                taxonomy: taxonomy,
                                q: params.term || '',
                                nonce: (typeof DSI_CPB !== 'undefined') ? DSI_CPB.nonce : ''
                            };
                        },
                        processResults: function(data){
                            if (data && $.isArray(data)) {
                                return { results: data };
                            }
                            if (data && data.data && $.isArray(data.data)) {
                                return { results: data.data };
                            }
                            return { results: [] };
                        },
                        cache: true
                    }
                });
            });
        }
    });
})(jQuery);
