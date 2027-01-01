import User from 'flarum/common/models/User';

declare module 'flarum/common/models/Forum' {
  export default interface Forum {
    topPosters(): (User | undefined)[] | false;
  }
}
