import app from 'flarum/common/app';
import Widgets from 'ext:fof/forum-widgets-core/common/extend/Widgets';

import TopPostersWidget from './components/TopPostersWidget';

export default function () {
  new Widgets()
    .add({
      key: 'topPosters',
      component: TopPostersWidget,
      // The server sends nobody to those who may not see them.
      isDisabled: () => !(app.forum.topPosters() || []).some(Boolean),
      isUnique: true,
      placement: 'end',
      position: 3,
    })
    .extend(app, 'fof-top-posters-widget');
}
