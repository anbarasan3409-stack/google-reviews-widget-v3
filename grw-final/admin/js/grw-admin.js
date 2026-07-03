jQuery(function($){
    'use strict';
    var selPid='', selName='', searchTimer=null;

    /* Tab nav */
    $('.grwa-nav-link').on('click',function(e){
        e.preventDefault();
        var t=$(this).data('tab');
        $('.grwa-nav-link').removeClass('active');
        $(this).addClass('active');
        $('.grwa-tab').hide();
        $('#tab-'+t).show();
    });

    /* Range slider */
    $('#grwa-rs').on('input change',function(){ $('#grwa-rv').text(this.value); });

    /* Layout picker */
    $(document).on('change','input[name="layout"]',function(){
        $('.grwa-layout-opt').removeClass('active');
        $(this).closest('.grwa-layout-opt').addClass('active');
    });

    /* Status helper */
    function setStatus(type,msg){
        var $s=$('#grw-search-status');
        $s.text(msg).attr('class','grwa-status '+type).show();
    }
    function clearStatus(){ $('#grw-search-status').hide().text(''); }

    function setSelected(pid,name){
        selPid=pid; selName=name;
        $('#grw-connect-btn').prop('disabled',!pid);
        if(pid) setStatus('ok','Found: '+name+'. Click Connect.');
    }
    function clearSel(){
        selPid=''; selName='';
        $('#grw-connect-btn').prop('disabled',true);
        clearStatus();
    }

    /* Search input */
    $('#grw-search-input').on('input',function(){
        var q=$(this).val().trim();
        clearTimeout(searchTimer);
        $('#grw-ac').removeClass('open').empty();
        clearSel();
        if(q.length<3) return;

        /* Raw Place ID */
        if(/^ChIJ[A-Za-z0-9_\-]+$/.test(q)){ setSelected(q,q); return; }

        /* Google Maps URL — resolve server-side */
        if(q.indexOf('google.com')!==-1||q.indexOf('maps.app')!==-1||q.indexOf('goo.gl')!==-1){
            setStatus('info','Resolving URL...');
            $.post(GRW_Admin.ajax,{action:'grw_resolve',nonce:GRW_Admin.nonce,input:q},function(r){
                if(r.success&&r.data.place_id){ setSelected(r.data.place_id,r.data.place_name); }
                else{ setStatus('err','Could not resolve URL. Try typing your business name.'); }
            }).fail(function(){ setStatus('err','Request failed.'); });
            return;
        }

        /* Text autocomplete */
        searchTimer=setTimeout(function(){
            $.post(GRW_Admin.ajax,{action:'grw_autocomplete',nonce:GRW_Admin.nonce,q:q},function(r){
                var $ac=$('#grw-ac').empty();
                if(r.success&&r.data&&r.data.length){
                    r.data.slice(0,6).forEach(function(p){
                        var main=(p.structured_formatting&&p.structured_formatting.main_text)||p.description;
                        var sub=(p.structured_formatting&&p.structured_formatting.secondary_text)||'';
                        $('<div class="grwa-ac-item">').html(
                            '<div class="grwa-ac-main">'+esc(main)+'</div>'+
                            (sub?'<div class="grwa-ac-sub">'+esc(sub)+'</div>':'')
                        ).data({pid:p.place_id,name:p.description}).appendTo($ac);
                    });
                    $ac.addClass('open');
                } else {
                    $ac.html('<div class="grwa-ac-item grwa-ac-none">No results. Paste a Google Maps URL or Place ID.</div>').addClass('open');
                    selPid='__text__'+q; selName=q;
                    $('#grw-connect-btn').prop('disabled',false);
                }
            });
        },380);
    });

    $(document).on('click','.grwa-ac-item',function(){
        var pid=$(this).data('pid'), name=$(this).data('name');
        if(!pid) return;
        $('#grw-ac').removeClass('open').empty();
        setSelected(pid,name);
        $('#grw-search-input').val(name);
    });
    $(document).on('click',function(e){
        if(!$(e.target).closest('.grwa-search-box').length) $('#grw-ac').removeClass('open');
    });

    /* Connect */
    $('#grw-connect-btn').on('click',function(){
        if(!selPid){ setStatus('err','Select a business first.'); return; }
        $('#grw-connect-btn').hide(); $('#grw-connecting').show();
        setStatus('info','Connecting...');
        function doConnect(pid,name){
            $.post(GRW_Admin.ajax,{action:'grw_connect',nonce:GRW_Admin.nonce,place_id:pid,place_name:name},function(r){
                if(r.success){ setStatus('ok','Connected! Reloading...'); setTimeout(function(){location.reload();},700); }
                else{ setStatus('err','Failed: '+(r.data&&r.data.msg||'Check API key.')); $('#grw-connecting').hide(); $('#grw-connect-btn').show(); }
            }).fail(function(){ setStatus('err','Request failed.'); $('#grw-connecting').hide(); $('#grw-connect-btn').show(); });
        }
        if(selPid.indexOf('__text__')===0){
            $.post(GRW_Admin.ajax,{action:'grw_resolve',nonce:GRW_Admin.nonce,input:selPid.replace('__text__','')},function(r){
                if(r.success&&r.data.place_id){ doConnect(r.data.place_id,r.data.place_name); }
                else{ setStatus('err','No business found. Try a Google Maps URL.'); $('#grw-connecting').hide(); $('#grw-connect-btn').show(); }
            });
        } else { doConnect(selPid,selName); }
    });

    /* Disconnect */
    $('#grw-disconnect').on('click',function(){
        if(!confirm('Disconnect and change business?')) return;
        $(this).prop('disabled',true).text('...');
        $.post(GRW_Admin.ajax,{action:'grw_disconnect',nonce:GRW_Admin.nonce},function(){ location.reload(); });
    });

    /* Sync now */
    $('#grw-sync-now').on('click',function(){
        var $b=$(this).prop('disabled',true).text('Syncing...');
        $.post(GRW_Admin.ajax,{action:'grw_flush',nonce:GRW_Admin.nonce},function(){
            $b.prop('disabled',false).text('\u8635 Sync Now');
            $('#grw-sync-ok').show().delay(2500).fadeOut();
        });
    });

    /* Save API key */
    $('#grwa-save-key').on('click',function(){
        var key=$('#grwa-api-key').val().trim();
        if(!key) return;
        var $b=$(this).prop('disabled',true).text('Saving...');
        $.post(GRW_Admin.ajax,{action:'grw_save_key',nonce:GRW_Admin.nonce,api_key:key},function(){
            $b.prop('disabled',false).text('Save Key');
            $('#grwa-key-ok').show().delay(2500).fadeOut();
        });
    });

    /* Collect widget settings */
    function collect(){
        var d={action:'grw_save',nonce:GRW_Admin.nonce};
        d.layout         =$('input[name="layout"]:checked').val()||'carousel';
        d.card_style     =$('select[name="card_style"]').val();
        d.accent         =$('input[name="accent"]').val();
        d.radius         =$('#grwa-rs').val();
        d.min_rating     =$('select[name="min_rating"]').val();
        d.max_reviews    =$('input[name="max_reviews"]').val();
        d.sort           =$('select[name="sort"]').val();
        d.truncate_chars =$('input[name="truncate_chars"]').val();
        d.cache_ttl      =$('input[name="cache_ttl"]').val();
        d.show_header    =$('input[name="show_header"]').is(':checked')?1:0;
        d.show_verified  =$('input[name="show_verified"]').is(':checked')?1:0;
        d.show_date      =$('input[name="show_date"]').is(':checked')?1:0;
        d.show_new_badge =$('input[name="show_new_badge"]').is(':checked')?1:0;
        d.auto_sync      =$('input[name="auto_sync"]').is(':checked')?1:0;
        d.sync_interval  =$('select[name="sync_interval"]').val();
        d.api_key        =$('#grwa-api-key').val();
        return d;
    }
    $('#grwa-save-settings').on('click',function(){
        var $b=$(this).prop('disabled',true).text('Saving...');
        $.post(GRW_Admin.ajax,collect(),function(){
            $b.prop('disabled',false).text('Save Settings');
            $('#grwa-save-ok').show().delay(2500).fadeOut();
        });
    });
    $('#grwa-save-sync').on('click',function(){
        var $b=$(this).prop('disabled',true).text('Saving...');
        $.post(GRW_Admin.ajax,collect(),function(){
            $b.prop('disabled',false).text('Save Sync Settings');
            $('#grwa-sync-saved').show().delay(2500).fadeOut();
        });
    });

    /* Flush cache */
    $('#grwa-flush').on('click',function(){
        var $b=$(this).prop('disabled',true).text('Clearing...');
        $.post(GRW_Admin.ajax,{action:'grw_flush',nonce:GRW_Admin.nonce},function(){
            $b.prop('disabled',false).text('Clear Cache');
            $('#grwa-flush-ok').show().delay(2500).fadeOut();
        });
    });

    /* Copy webhook */
    $('#grwa-copy-hook').on('click',function(){
        var url=$('#grwa-webhook').text().trim();
        navigator.clipboard?navigator.clipboard.writeText(url):function(){var ta=$('<textarea>').val(url).appendTo('body').select();document.execCommand('copy');ta.remove();}();
        $('#grwa-copy-ok').show().delay(2000).fadeOut();
    });

    function esc(s){ return String(s||'').replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
});
