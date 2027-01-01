"""Run against the demo with MCP_ENABLED=true and the restricted reader configured."""
import json,os,urllib.request,urllib.error,subprocess
url=os.getenv('BASE_URL','http://127.0.0.1:8080')+'/mcp'
def call(method,params,token):
    body=json.dumps(dict(jsonrpc='2.0',id=1,method=method,params=params)).encode()
    r=urllib.request.Request(url,data=body,headers={'Authorization':'Bearer '+token,'Content-Type':'application/json'})
    try:
        with urllib.request.urlopen(r) as response:
            assert not response.headers.get('Set-Cookie'), 'Stateless endpoints must not start a session'
            return json.load(response)
    except urllib.error.HTTPError as ex:return ex.code
email='demo0@example.invalid'
def command(*args):
    return subprocess.check_output(['php','artisan','jdoss:token',email,*args],text=True).strip()
key=command()
assert call('initialize',{},key)['result']['serverInfo']['name']=='jdoss-cmms'
assert all(t['annotations']['readOnlyHint'] for t in call('tools/list',{},key)['result']['tools'])
def tool(name,**args):
    return call('tools/call',dict(name=name,arguments=args),key)
assert 'error' in tool('execute_sql')
assert 'error' in tool('search_orders',site=999999)
assert 'error' in tool('search_assets',unknown='bad')
data=json.loads(tool('search_orders')['result']['content'][0]['text'])
assert data and len({o['assignee'] for o in data})==1 and all('cost' not in o for o in data)
def rest(path):
    r=urllib.request.Request(url[:-4]+'/api/v1/'+path,headers={'Authorization':'Bearer '+key})
    try:
        with urllib.request.urlopen(r) as response:
            assert not response.headers.get('Set-Cookie'), 'Stateless endpoints must not start a session'
            return json.load(response)
    except urllib.error.HTTPError as ex:return ex.code
assert rest('orders')['data']==data
assert rest('assets?site=999999')==400
assert rest('users')==400
assert rest('reliability')['data']
assert 'error' not in tool('search_downtime')
command('--revoke')
assert rest('parts')==401
assert call('tools/list',{},key)==401
print('MCP tool scope, site boundaries, assignment filtering and revocation passed')
