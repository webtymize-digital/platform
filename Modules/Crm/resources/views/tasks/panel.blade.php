<h2 style="margin:0 0 4px;">{{ $task->title }}</h2>
<div style="margin:6px 0 16px;"><a href="{{ route('crm.tasks.show', $task->id) }}" style="font-size:13px;">Tam sayfada aç</a></div>
@include('crm::tasks._details')
