// Compatibility adapter: keep news-specific stable attachment ownership.
import {uploadNews} from '../site-editor/media-client.js';
import {editPhoto as sharedPhoto} from '../site-editor/media-dialog.js?v=20261126-2';
export {pickFile} from '../file_manager/choose.js?v=20261126-2';
export {uploadNews as upload};
export function editPhoto({current='',cover=false,token,newsId='',owner=''}) {
  return sharedPhoto({current,cover,presetScope:cover?'newstape':null,send:(file,kind)=>uploadNews(file,kind,token,newsId,owner)});
}
