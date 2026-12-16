/* Home change history: native CRM transport, safe text rendering and opaque page cursors. */
(function ($) {
    'use strict';
    function element(tag,className,text) { var node=document.createElement(tag); if (className) { node.className=className; } if (text!==undefined) { node.textContent=String(text); } return node; }
    function Reader(root,mini) {
        this.root=$(root); this.mini=!!mini; this.state=JSON.parse(this.root.attr('data-state'));
        this.labels=JSON.parse(this.root.attr('data-labels')); this.filters=$.extend({},this.state.filters);
        this.feed=this.root.find('.ah-feed'); this.status=this.root.find('.ah-status'); this.cursors=['']; this.position=0; this.busy=false; this.pending=null; this.actors={};
        var self=this;
        if (mini) { this.root.find('[name=scope]').val(this.filters.scope).on('change',function () { self.filters.scope=this.value; self.widgetLink(); self.load('',true); }); this.widgetLink(); }
        else {
            $.each(this.filters,function (name,value) { self.root.find('[name="'+name+'"]').val(value); });
            if (this.filters.actor!=='all' && !this.root.find('[name=actor] option').filter(function () { return this.value===self.filters.actor; }).length) { this.root.find('[name=actor]').append($(element('option','','#'+this.filters.actor)).val(this.filters.actor)).val(this.filters.actor); }
            this.customDates();
            this.root.find('form').on('submit',function (event) { event.preventDefault(); self.apply(); });
            this.root.find('select,input[type=date]').on('change',function () { self.customDates(); self.apply(); });
            var timer; this.root.find('[name=search]').on('input',function () { clearTimeout(timer); timer=setTimeout(function () { self.apply(); },350); });
            this.root.find('.ah-reset').on('click',function () { clearTimeout(timer); self.filters={range:'7',from:'',to:'',module:'all',actor:'all',kind:'all',scope:'all',search:''}; $.each(self.filters,function (key,value) { self.root.find('[name="'+key+'"]').val(value); }); self.customDates(); self.load('',true); });
            this.root.find('.ah-next').on('click',function () { if (!self.busy && self.state.next) { self.position++; self.cursors[self.position]=self.state.next; self.load(self.state.next,false); } });
            this.root.find('.ah-previous').on('click',function () { if (!self.busy && self.position>0) { self.position--; self.load(self.cursors[self.position],false); } });
        }
        this.load('',true);
    }
    Reader.prototype.label=function (key) { return this.labels[key] || key; };
    Reader.prototype.widgetLink=function () { this.root.find('.ah-widget-footer>a').attr('href','index.php?module=Home&view=ActivityHistory&scope='+encodeURIComponent(this.filters.scope)); };
    Reader.prototype.customDates=function () { this.root.find('.ah-custom-date').prop('hidden',this.root.find('[name=range]').val()!=='custom'); };
    Reader.prototype.apply=function () { var self=this; this.root.find('input[name],select[name]').each(function () { self.filters[this.name]=this.value; }); this.load('',true); };
    Reader.prototype.controls=function () { this.root.find('.ah-previous').prop('disabled',this.busy || this.position===0); this.root.find('.ah-next').prop('disabled',this.busy || !this.state.next); this.feed.attr('aria-busy',this.busy?'true':'false'); };
    Reader.prototype.load=function (cursor,reset) {
        var self=this;
        if (reset) { this.cursors=['']; this.position=0; }
        if (this.busy) { this.pending={filters:$.extend({},this.filters),cursor:cursor,reset:reset}; return; }
        this.busy=true; this.controls(); this.status.removeClass('alert alert-error').text(this.label('loading'));
        var params={module:'Home',action:'ActivityHistory',filters:$.extend({},this.filters),cursor:cursor || ''};
        if (this.mini) { params.widgetid=this.state.widgetid; }
        function finish(response,transportError) {
            self.busy=false;
            if (self.pending) { var pending=self.pending; self.pending=null; self.filters=pending.filters; self.load(pending.cursor,pending.reset); return; }
            if (!transportError && response && response.success) { self.state=$.extend({},self.state,response.result); self.render(); }
            else { self.status.addClass('alert alert-error').text(response && response.error ? response.error.message : self.label('error')); self.feed.empty(); self.state.next=''; }
            self.controls();
        }
        AppConnector.request(params).then(function (response) { finish(response,false); },function () { finish(null,true); });
    };
    Reader.prototype.icon=function (kind) { var n=element('span','ah-event-icon ah-'+kind,{update:'✎',comment:'≡',create:'+',restore:'↶',relation:'↔'}[kind] || '·'); n.setAttribute('aria-hidden','true'); return n; };
    Reader.prototype.description=function (event) { return event.kind==='update' ? (event.changes.length===1 ? event.changes[0].field+' '+this.label('changed') : event.changes.length+' '+this.label('update')) : this.label(event.kind); };
    Reader.prototype.details=function (body,event) {
        var self=this; $(body).empty();
        if (event.comment) { body.appendChild(element('p','',event.comment)); }
        if (event.changes.length) {
            var wrap=element('div','ah-diff-wrap'),table=element('table','table table-condensed'),head=element('thead'),headers=element('tr');
            $.each(['field','old','new'],function (_,key) { var th=element('th','',self.label(key)); th.scope='col'; headers.appendChild(th); }); head.appendChild(headers); table.appendChild(head);
            var tbody=element('tbody'); $.each(event.changes,function (_,change) { var tr=element('tr'); tr.appendChild(element('td','',change.field)); tr.appendChild(element('td','ah-old',change.old || '—')); tr.appendChild(element('td','ah-new',change.value || '—')); tbody.appendChild(tr); });
            table.appendChild(tbody); wrap.appendChild(table); body.appendChild(wrap);
        }
        if (event.truncated) { body.appendChild(element('p','ah-search-note',this.label('truncated'))); }
        var open=element('a','',this.label('open')+' →'); open.href=event.url; body.appendChild(open);
    };
    Reader.prototype.expand=function (row,body,event) {
        var self=this,loading=false;
        if (event.detailsLoaded) { this.details(body,event); return; }
        row.addEventListener('toggle',function () {
            if (!row.open || loading || event.detailsLoaded) { return; }
            loading=true; $(body).empty().append(element('p','',self.label('loading')));
            AppConnector.request({module:'Home',action:'ActivityHistory',mode:'detail',key:event.key}).then(function (response) {
                loading=false; if (!document.documentElement.contains(row)) { return; }
                if (response && response.success) { event.detailsLoaded=true; self.details(body,response.result); }
                else { $(body).empty().append(element('p','alert alert-error',response && response.error ? response.error.message : self.label('error'))); }
            },function () { loading=false; $(body).empty().append(element('p','alert alert-error',self.label('error'))); });
        });
    };
    Reader.prototype.render=function () {
        var self=this,events=this.state.events || []; this.feed.empty();
        if (this.state.cursor) { this.cursors[this.position]=this.state.cursor; }
        this.status.text(this.mini?'':events.length+' '+this.label('items'));
        if (!events.length) { this.feed.append(element('div','ah-empty',this.state.hasMore ? this.label('partial') : this.label('empty'))); }
        var lastDay='';
        $.each(events,function (_,event) {
            var row,main=element('div','ah-event-main');
            if (self.mini) {
                row=element('div','ah-mini-event'); var link=element('a','ah-title',event.title); link.href=event.url;
                main.appendChild(link); main.appendChild(element('div','ah-meta',self.description(event))); main.appendChild(element('div','ah-meta',event.actor+' · '+event.date));
                row.appendChild(self.icon(event.kind)); row.appendChild(main);
            } else {
                if (event.day!==lastDay) { var dayText=event.dayDisplay || event.day; if (event.day===self.state.today) { dayText=self.label('today')+' · '+dayText; } else if (event.day===self.state.yesterday) { dayText=self.label('yesterday')+' · '+dayText; } self.feed.append(element('h3','ah-day',dayText)); lastDay=event.day; }
                row=element('details','ah-event'); row.setAttribute('data-event',event.key); var summary=element('summary');
                var title=element('div','ah-title',event.title); title.appendChild(element('span','ah-module',event.moduleLabel));
                main.appendChild(title); var meta=element('div','ah-meta',event.actor+' · '+event.date+' · '+self.description(event)); main.appendChild(meta);
                summary.appendChild(self.icon(event.kind)); summary.appendChild(main); summary.appendChild(element('span','ah-kind',self.label(event.kind))); summary.appendChild(element('span','ah-chevron','›')); row.appendChild(summary);
                var body=element('div','ah-details'); row.appendChild(body); self.expand(row,body,event);
            }
            self.feed.append(row);
        });
        if (!this.mini) {
            $.extend(this.actors,this.state.actors || {}); var select=this.root.find('[name=actor]'),selected=select.val();
            $.each(this.actors,function (id,name) { var option=select.find('option').filter(function () { return this.value===id; }); if (option.length) { option.text(name); } else { select.append($(element('option','',name)).val(id)); } }); select.val(selected);
            this.root.find('.ah-page-number').text(this.label('page')+' '+(this.position+1));
            if (this.state.partial) { this.status.append(element('div','ah-search-note',this.label('partial'))); }
            if (this.filters.search) { this.status.append(element('div','ah-search-note',this.label('searchHint'))); }
        }
    };
    window.Home_ActivityHistory_Reader=Reader;
    if (window.Vtiger_Widget_Js) {
        var HistoryBase=window.Vtiger_History_Widget_Js || Vtiger_Widget_Js;
        HistoryBase('Vtiger_History_Widget_Js',{}, {
            postLoadWidget:function () { var root=this.getContainer().find('.activity-history'); if (!root.length) { this._super(); return; } this.reader=new Reader(root,true); this.restrictContentDrag(); },
            refreshWidget:function () { if (this.reader) { this.reader.load('',true); } else { this._super(); } },
            registerSectionClick:function () { if (!this.reader) { this._super(); } },
            registerFilterChangeEvent:function () { if (!this.reader) { this._super(); } }
        });
    }
    $(function () { $('.activity-history.ah-page').each(function () { if (!$(this).data('historyReader')) { $(this).data('historyReader',new Reader(this,false)); } }); });
})(jQuery);
