// Compatibility adapter: keep news-specific stable attachment ownership.
import {uploadNews} from '/templates/admin/assets/core/site-editor/media-client.js';
import {editPhoto as sharedPhoto} from '/templates/admin/assets/core/site-editor/media-dialog.js?v=20261126-2';
export {pickFile} from '/templates/admin/assets/core/file_manager/choose.js?v=20261126-3';
export {uploadNews as upload};
export function editPhoto({current='',cover=false,token,newsId='',owner=''}) {
  return sharedPhoto({current,cover,send:(file,kind)=>uploadNews(file,kind,token,newsId,owner)});
}
