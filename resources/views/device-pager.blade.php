@if($rows && ($rows->hasMorePages() || !$rows->onFirstPage()))
@php($params=$device?['device'=>$device->id,'type'=>$type]:[])
<div class="sf-pager">
@if(!$rows->onFirstPage())<a href="{{ $url($params+['page'=>$rows->currentPage()-1]) }}">上一页</a>@endif
<span>第 {{ $rows->currentPage() }} 页</span>
@if($rows->hasMorePages())<a href="{{ $url($params+['page'=>$rows->currentPage()+1]) }}">下一页</a>@endif
</div>
@endif
