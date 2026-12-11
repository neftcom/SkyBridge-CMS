"""Loopback-only compatible provider for the standalone interpretation tests."""
from contextlib import contextmanager
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
from threading import Thread


@contextmanager
def report_provider(env, revoke):
    requests = []

    class Provider(BaseHTTPRequestHandler):
        def reply(self, body):
            raw = json.dumps(body).encode()
            self.send_response(200)
            self.send_header('Content-Type', 'application/json')
            self.send_header('Content-Length', str(len(raw)))
            self.end_headers()
            self.wfile.write(raw)

        def do_GET(self):
            self.reply({'data': [{'id': 'handbook-test'}]})

        def do_POST(self):
            payload = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
            packet = json.loads(payload['messages'][-1]['content'])
            requests.append(packet)
            if len(requests) == 4:
                revoke()
            if 'sections' in packet:
                rows = [{'id': s['reference']['id'], 'text': 'Test reading ' + s['reference']['id']} for s in packet['sections']]
                if len(requests) == 3:
                    rows[0]['id'] = 'unlisted-reference'
                answer = {'sections': rows[::-1], 'synthesis': 'Fixture synthesis.', 'limits': 'Fixture limits.'}
            else:
                answer = {'explanation': 'Fixture compact reading.'}
            self.reply({'choices': [{'message': {'content': json.dumps(answer)}}]})

        def log_message(self, fmt, *args):
            pass

    with ThreadingHTTPServer(('127.0.0.1', 0), Provider) as server:
        env.update(SPS_AI_URL=f'http://127.0.0.1:{server.server_port}/v1/chat/completions',
                   SPS_AI_MODEL='handbook-test', SPS_AI_KEY='fixture-only')
        thread = Thread(target=server.serve_forever, daemon=True)
        thread.start()
        try:
            yield requests
        finally:
            server.shutdown()
            thread.join()


ENABLE_TASK = """define('DR',getcwd()); require DR.'/system/ai/client.php';
$module=getenv('CMS_TEST_METHOD'); $task=array_key_first(cms_ai_requests()[$module]);
sps_ai_profile_change('profile-test',['connection_id'=>'host'],'sps_ai_check');
cms_ai_permission_save(['module_id'=>$module,'ai_task'=>$task,'ai_profile'=>'host',
  'permission_revision'=>cms_ai_permission_revision(null),
  'choice_revision'=>cms_ai_choice_revision(cms_ai_requests()[$module][$task],cms_ai_connections(sps_ai_saved()))]);
cms_ai_master_save(['master_enabled'=>'1','execution_epoch'=>cms_ai_epoch(sps_ai_saved())]);
"""

DISABLE_AI = """define('DR',getcwd()); require DR.'/system/ai/client.php';
cms_ai_master_save(['master_enabled'=>'0','execution_epoch'=>cms_ai_epoch(sps_ai_saved())]);
"""
