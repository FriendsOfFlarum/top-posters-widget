import { jest } from '@jest/globals';
import bootstrapForum from '@flarum/jest-config/src/bootstrap/forum';
import { makeUser } from '@flarum/jest-config/factory';
import flatten from 'flat';
import jsYaml from 'js-yaml';
import fs from 'fs';
import path from 'path';
import mq from 'mithril-query';
import app from 'flarum/forum/app';
import TopPostersWidget from '../../../src/common/components/TopPostersWidget';
import registerWidget from '../../../src/common/registerWidget';
import Widgets from '../../stubs/forum-widgets-core/common/extend/Widgets';
import forumExtenders from '../../../src/forum/extend';

beforeAll(() => bootstrapForum());

describe('TopPostersWidget', () => {
  /** The users the server ranks, in the order its relationship lists them (by id, not by rank). */
  const serve = (posters: { id: string; username: string; count: number; label: string }[]) => {
    posters.forEach(({ id, username }) =>
      app.store.pushObject(makeUser({ id, attributes: { username, displayName: username, slug: username, joinTime: '2020-05-21T11:51:06+00:00' } }))
    );

    app.forum.pushData({
      attributes: {
        'fof-top-posters-widget.topPosterCounts': Object.fromEntries(posters.map(({ id, label }) => [id, label])),
        'fof-top-posters-widget.topPosterRawCounts': Object.fromEntries(posters.map(({ id, count }) => [id, count])),
      },
      relationships: { topPosters: { data: posters.map(({ id }) => ({ type: 'users', id })) } },
    } as any);
  };

  const names = (widget: any): string[] =>
    Array.from(widget.find('.FoF-TopPostersWidget-users-item-name') as any[]).map((node: any) => node.textContent);

  const values = (widget: any): string[] =>
    Array.from(widget.find('.FoF-TopPostersWidget-users-item-value') as any[]).map((node: any) => node.textContent.trim());

  beforeAll(() => {
    app.boot();

    forumExtenders.forEach((extender: any) => extender.extend(app, { name: 'fof-top-posters-widget' }));

    const locale = jsYaml.load(fs.readFileSync(path.resolve(process.cwd(), '../locale/en.yml'), 'utf8')) as object;
    app.translator.addTranslations(flatten(locale));

    app.routes.user = { path: '/u/:username', component: {} } as any;
  });

  describe('ranking', () => {
    it('puts the most active poster first, even when their count is shown abbreviated', () => {
      serve([
        { id: '2', username: 'few', count: 5, label: '5' },
        { id: '3', username: 'most', count: 1500, label: '1.50K' },
        { id: '4', username: 'many', count: 999, label: '999' },
      ]);

      const widget = mq(TopPostersWidget as any, { state: {} });

      expect(names(widget)).toEqual(['most', 'many', 'few']);
      expect(values(widget)).toEqual(['1.50K', '999', '5']);
    });
  });

  describe('loading', () => {
    afterEach(() => jest.restoreAllMocks());

    it('shows the members the forum came with at once, without requesting them', () => {
      const find = jest.spyOn(app.store, 'find');
      serve([{ id: '2', username: 'few', count: 5, label: '5' }]);

      const widget = mq(TopPostersWidget as any, { state: {} });

      expect(names(widget)).toEqual(['few']);
      expect(widget).not.toHaveElement('.LoadingIndicator');
      expect(find).not.toHaveBeenCalled();
    });
  });

  describe('visibility', () => {
    it('is shown only when the server sent members', () => {
      registerWidget();
      const { isDisabled } = Widgets.registered[0];

      serve([]);
      expect(isDisabled()).toBe(true);

      serve([{ id: '2', username: 'few', count: 5, label: '5' }]);
      expect(isDisabled()).toBe(false);

      app.forum.pushData({ relationships: { topPosters: { data: [{ type: 'users', id: '404' }] } } } as any);
      expect(isDisabled()).toBe(true);
    });
  });
});
