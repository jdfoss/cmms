<!doctype html><html lang="en"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Connect to JDOSS CMMS</title>
<style>body{font:16px/1.6 system-ui;max-width:34rem;padding:2rem;margin:auto;color:#14314b;overflow-wrap:anywhere}label{display:block;padding:.5rem}button{padding:12px 16px;border:0;border-radius:8px;cursor:pointer}button[value=allow]{background:#067767;color:white}</style>
<h1>Connect {{ $client }}</h1>
<p>Signed in as {{ $u->name }}. Allow this application to read selected records across your authorised sites for one hour. It can retain copies of returned data.</p>
<p>Return address<br>{{ $callback }}</p>
<form method="post" action="/oauth/authorize">@csrf
@foreach($d as $k=>$v)<input type="hidden" name="{{$k}}" value="{{$v}}">@endforeach
@foreach($tools as $tool)<label><input type="checkbox" name="tools[]" value="{{$tool}}"> {{ucfirst($tool)}}</label>@endforeach
<p>Select at least one category to allow access.</p>
<button name="decision" value="allow">Allow selected</button> <button name="decision" value="deny">Deny</button>
</form></html>
