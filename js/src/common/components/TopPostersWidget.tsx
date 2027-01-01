import app from 'flarum/common/app';
import type Mithril from 'mithril';
import Avatar from 'flarum/common/components/Avatar';
import Icon from 'flarum/common/components/Icon';
import Widget, { WidgetAttrs } from 'ext:fof/forum-widgets-core/common/components/Widget';
import type User from 'flarum/common/models/User';
import Link from 'flarum/common/components/Link';
import extractText from 'flarum/common/utils/extractText';

export default class TopPostersWidget extends Widget<WidgetAttrs> {
  className(): string {
    return 'FoF-TopPostersWidget';
  }

  icon(): string {
    return 'fas fa-sort-numeric-down';
  }

  title(): string {
    return extractText(app.translator.trans('fof-top-posters-widget.forum.widget.title'));
  }

  description(): string {
    return '';
  }

  content(): Mithril.Children {
    const counts: Record<string, string> = app.forum.attribute('fof-top-posters-widget.topPosterCounts');

    return (
      <div className="FoF-TopPostersWidget-users">
        {this.users().map((user: User) => (
          <Link href={app.route('user', { username: user.slug() })} className="FoF-TopPostersWidget-users-item">
            <div className="FoF-TopPostersWidget-users-item-avatar">
              <Avatar user={user} />
            </div>
            <div className="FoF-TopPostersWidget-users-item-content">
              <div className="FoF-TopPostersWidget-users-item-name">{user.displayName()}</div>
              <div className="FoF-TopPostersWidget-users-item-value">
                <Icon name="fas fa-comment-dots" /> {counts[user.id()!]}
              </div>
            </div>
          </Link>
        ))}
      </div>
    );
  }

  /** The top posters, most posts first. The server lists them in no particular order. */
  protected users(): User[] {
    const counts: Record<string, number> = app.forum.attribute('fof-top-posters-widget.topPosterRawCounts') || {};

    return (app.forum.topPosters() || []).filter((user): user is User => !!user).sort((a, b) => (counts[b.id()!] ?? 0) - (counts[a.id()!] ?? 0));
  }
}
