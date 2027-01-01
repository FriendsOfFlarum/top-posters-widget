import type Mithril from 'mithril';
import Widget, { WidgetAttrs } from 'ext:fof/forum-widgets-core/common/components/Widget';
import type User from 'flarum/common/models/User';
export default class TopPostersWidget extends Widget<WidgetAttrs> {
    className(): string;
    icon(): string;
    title(): string;
    description(): string;
    content(): Mithril.Children;
    /** The top posters, most posts first. The server lists them in no particular order. */
    protected users(): User[];
}
