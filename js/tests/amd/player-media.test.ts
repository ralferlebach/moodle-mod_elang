// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Tests for how the player renders its medium.
 *
 * Which element for which descriptor, provider embeds and their consent,
 * the stage of the overlay modes with its fullscreen control, the warning for
 * an undecodable video track and the measured height budget.
 *
 * @module     mod_elang/tests/amd/player-media
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {compilePlayerFirst, NOMEDIA, settle, startPlayer, VIDEOFILE} from '../support/player';

compilePlayerFirst();

const region = (player: HTMLElement): HTMLElement => player.querySelector('[data-region="media"]') as HTMLElement;

/**
 * Give an element a property value jsdom cannot produce (it decodes no media).
 *
 * @param element The element
 * @param values Property name to value
 */
const fake = (element: object, values: Record<string, unknown>): void => {
    Object.entries(values).forEach(([name, value]) => {
        Object.defineProperty(element, name, {value, configurable: true, writable: true});
    });
};

const overlay = (position: string): Record<string, string> => ({subtitleposition: position, cuepausemode: 'auto',
    effectivesubtitleposition: position, effectivecuepausemode: 'auto'});

afterEach(() => {
    document.body.innerHTML = '';
    window.sessionStorage.clear();
    jest.restoreAllMocks();
});

describe('file and URL media', () => {
    test('a video file becomes a video element with poster, metadata preload and one source per encoding', async() => {
        const media = {...VIDEOFILE, files: [
            {url: 'https://moodle.test/clip.webm', filename: 'clip.webm', mimetype: 'video/webm'},
            {url: 'https://moodle.test/clip.mp4', filename: 'clip.mp4', mimetype: ''},
        ]};
        const p = await startPlayer({exercise: {media}});

        const video = region(p.player).firstElementChild as HTMLVideoElement;
        expect(video.tagName).toBe('VIDEO');
        expect(video.controls).toBe(true);
        expect(video.preload).toBe('metadata');
        expect(video.getAttribute('poster')).toBe(VIDEOFILE.posterurl);
        const sources = Array.from(video.querySelectorAll('source'));
        expect(sources.map((source) => source.src)).toEqual(['https://moodle.test/clip.webm', 'https://moodle.test/clip.mp4']);
        expect(sources[0].type).toBe('video/webm');
        // An unknown type is left for the browser to sniff rather than declared empty.
        expect(sources[1].hasAttribute('type')).toBe(false);
        expect(p.player.classList.contains('mod_elang-position-below')).toBe(true);
    });

    test('an audio file becomes an audio element and gets no poster', async() => {
        const media = {...VIDEOFILE, mimetype: 'audio/mpeg',
            files: [{url: 'https://moodle.test/a.mp3', filename: 'a.mp3', mimetype: 'audio/mpeg'}]};
        const p = await startPlayer({exercise: {media}});

        const audio = region(p.player).firstElementChild as HTMLAudioElement;
        expect(audio.tagName).toBe('AUDIO');
        expect(audio.hasAttribute('poster')).toBe(false);
    });

    test('without a type on the medium, the first file decides between audio and video', async() => {
        const audio = await startPlayer({exercise: {media: {...VIDEOFILE, mimetype: '',
            files: [{url: 'https://moodle.test/a.ogg', filename: 'a.ogg', mimetype: 'audio/ogg'}]}}});
        expect(region(audio.player).firstElementChild?.tagName).toBe('AUDIO');
        document.body.innerHTML = '';

        const nofiles = await startPlayer({exercise: {media: {...VIDEOFILE, mimetype: '', posterurl: '', files: []}}});
        const video = region(nofiles.player).firstElementChild as HTMLVideoElement;
        expect(video.tagName).toBe('VIDEO');
        expect(video.hasAttribute('poster')).toBe(false);
    });

    test('a direct URL is the element\'s source', async() => {
        const p = await startPlayer({exercise: {media: {...NOMEDIA, kind: 'url', url: 'https://media.test/talk.mp4',
            mimetype: 'video/mp4'}}});

        const video = region(p.player).firstElementChild as HTMLVideoElement;
        expect(video.tagName).toBe('VIDEO');
        expect(video.src).toBe('https://media.test/talk.mp4');
    });

    test('a direct URL without any type information is played as video', async() => {
        const {mimetype: _mimetype, ...untyped} = {...NOMEDIA, kind: 'url', url: 'https://media.test/talk'};
        const p = await startPlayer({exercise: {media: untyped}});

        expect(region(p.player).firstElementChild?.tagName).toBe('VIDEO');
        expect(p.log.error).not.toHaveBeenCalled();
    });

    test('a direct URL of an audio type becomes an audio element', async() => {
        const p = await startPlayer({exercise: {media: {...NOMEDIA, kind: 'url', url: 'https://media.test/a.mp3',
            mimetype: 'audio/mpeg'}}});

        expect(region(p.player).firstElementChild?.tagName).toBe('AUDIO');
    });

    test('an exercise without a medium leaves the region empty and still works', async() => {
        const p = await startPlayer({exercise: {media: NOMEDIA}});

        expect(region(p.player).childElementCount).toBe(0);
        expect(p.status()).toBe(p.str.pack.player_ready);
    });

    test('an exercise without playback settings plays below the medium', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: null}});

        expect(p.player.classList.contains('mod_elang-position-below')).toBe(true);
        const transcript = p.player.querySelector('[data-region="transcript"]') as HTMLElement;
        expect(transcript.classList.contains('mod_elang-transcript-scroll')).toBe(true);
        expect(transcript.classList.contains('mod_elang-transcript-hidden')).toBe(false);
    });
});

describe('provider embeds', () => {
    const youtube = {...NOMEDIA, kind: 'provider', provider: 'youtube', providerref: 'dQw4w9WgXcQ', requiresconsent: false};

    test('a YouTube video without consent requirement embeds the privacy-enhanced player directly', async() => {
        const p = await startPlayer({exercise: {media: youtube}});

        const frame = region(p.player).querySelector('iframe') as HTMLIFrameElement;
        expect(frame.src).toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
        // Named for the provider as people know it, from the language pack.
        expect(frame.title).toBe(p.str.pack.provider_youtube);
        expect(frame.title).toBe('YouTube');
        expect(frame.className).toBe('mod_elang-embed');
        expect(frame.getAttribute('allowfullscreen')).toBe('allowfullscreen');
        expect(frame.getAttribute('loading')).toBe('lazy');
        // The provider learns the site, not the attempt URL.
        expect(frame.getAttribute('referrerpolicy')).toBe('strict-origin');
    });

    test('a Vimeo reference is URL-encoded into the embed address', async() => {
        const p = await startPlayer({exercise: {media: {...youtube, provider: 'vimeo', providerref: '76979871?h=a/b'}}});

        expect((region(p.player).querySelector('iframe') as HTMLIFrameElement).src)
            .toBe('https://player.vimeo.com/video/76979871%3Fh%3Da%2Fb');
    });

    test('an unknown provider renders nothing rather than guessing an address', async() => {
        const p = await startPlayer({exercise: {media: {...youtube, provider: 'dailymotion'}}});

        expect(region(p.player).childElementCount).toBe(0);
        expect(p.status()).toBe(p.str.pack.player_ready);
    });

    test('an embed has no playback clock, so the transcript is not synchronised', async() => {
        const p = await startPlayer({exercise: {media: youtube}});

        expect(p.player.querySelector('.mod_elang-current')).toBeNull();
    });

    describe('consent', () => {
        const consented = {...youtube, requiresconsent: true};

        test('nothing is loaded from the provider until the learner agrees, and the text names it everywhere', async() => {
            const p = await startPlayer({exercise: {media: consented}});

            const placeholder = region(p.player).querySelector('[data-region="providerconsent"]') as HTMLElement;
            expect(region(p.player).querySelector('iframe')).toBeNull();
            expect(placeholder.className).toBe('mod_elang-consent');
            const heading = placeholder.querySelector('.mod_elang-consent-heading') as HTMLElement;
            expect(heading.textContent).toBe('This video is provided by YouTube');
            const detailelement = placeholder.querySelector('.mod_elang-consent-detail') as HTMLElement;
            const detail = detailelement.textContent as string;
            // Every placeholder of the translation is filled, not only the first.
            expect(detail).not.toContain('{$a}');
            expect(detail).toBe(p.str.pack.player_consentdetail.split('{$a}').join('YouTube'));
            const button = placeholder.querySelector('button') as HTMLButtonElement;
            expect(button.type).toBe('button');
            expect(button.className).toBe('btn btn-primary');
            expect(button.dataset.action).toBe('acceptprovider');
            expect(button.textContent).toBe('Load the video from YouTube');
            // What agreeing means is read with the button, not only placed
            // above it where a screen-reader user tabbing to it never hears
            // it (#53 DoD1, Orca 46).
            expect(heading.id).not.toBe('');
            expect(detailelement.id).not.toBe('');
            expect(button.getAttribute('aria-describedby')).toBe(heading.id + ' ' + detailelement.id);
            expect(document.querySelectorAll('#' + heading.id)).toHaveLength(1);
        });

        test('agreeing loads the embed in place of the question and remembers it for the session', async() => {
            const p = await startPlayer({exercise: {media: consented}});

            (region(p.player).querySelector('[data-action="acceptprovider"]') as HTMLButtonElement).click();

            expect(region(p.player).querySelector('[data-region="providerconsent"]')).toBeNull();
            const frame = region(p.player).querySelector('iframe') as HTMLIFrameElement;
            expect(frame.src).toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
            // The pressed button is gone; the focus goes to what replaced it
            // rather than falling to the document (#53 DoD1).
            expect(document.activeElement).toBe(frame);
            expect(window.sessionStorage.getItem('mod_elang_provider_consent_youtube')).toBe('1');
            expect(window.localStorage.getItem('mod_elang_provider_consent_youtube')).toBeNull();
        });

        test('consent given earlier in the session is not asked again, for that provider only', async() => {
            window.sessionStorage.setItem('mod_elang_provider_consent_youtube', '1');
            const p = await startPlayer({exercise: {media: consented}});
            expect(region(p.player).querySelector('iframe')).not.toBeNull();
            document.body.innerHTML = '';

            const vimeo = await startPlayer({exercise: {media: {...consented, provider: 'vimeo'}}});
            expect(region(vimeo.player).querySelector('iframe')).toBeNull();
            expect(region(vimeo.player).querySelector('[data-region="providerconsent"]')).not.toBeNull();
        });

        test('storage that cannot be read means asking, not loading', async() => {
            const denied = new DOMException('The operation is insecure.', 'SecurityError');
            jest.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
                throw denied;
            });
            const p = await startPlayer({exercise: {media: consented}});

            expect(region(p.player).querySelector('iframe')).toBeNull();
            expect(region(p.player).querySelector('[data-region="providerconsent"]')).not.toBeNull();
            expect(p.log.debug).toHaveBeenCalledWith(denied);
        });

        test('storage that cannot be written still loads the agreed embed', async() => {
            const denied = new DOMException('Quota exceeded', 'QuotaExceededError');
            jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
                throw denied;
            });
            const p = await startPlayer({exercise: {media: consented}});

            (region(p.player).querySelector('[data-action="acceptprovider"]') as HTMLButtonElement).click();

            expect(region(p.player).querySelector('iframe')).not.toBeNull();
            expect(p.log.debug).toHaveBeenCalledWith(denied);
        });
    });
});

describe('overlay stage', () => {
    test.each(['overlaytop', 'overlaybottom'])('%s wraps medium and caption in a stage, caption beside the medium', async(position) => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay(position)}});

        const stage = region(p.player).firstElementChild as HTMLElement;
        expect(stage.className).toBe('mod_elang-media-stage');
        expect(stage.children[0].tagName).toBe('VIDEO');
        const caption = stage.children[1] as HTMLElement;
        expect(caption.dataset.region).toBe('captionoverlay');
        expect(caption.className).toBe('mod_elang-caption-overlay mod_elang-caption-' + position);
        // A media element may not contain flow content.
        expect(p.media().querySelector('[data-region="captionoverlay"]')).toBeNull();
        expect(p.player.classList.contains('mod_elang-position-' + position)).toBe(true);

        const transcript = p.player.querySelector('[data-region="transcript"]') as HTMLElement;
        expect(transcript.classList.contains('mod_elang-transcript-hidden')).toBe(true);
        expect(transcript.classList.contains('mod_elang-transcript-scroll')).toBe(false);
    });

    test('the stage takes the picture\'s ratio once metadata arrives', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay('overlaybottom')}});
        const stage = region(p.player).firstElementChild as HTMLElement;
        expect(stage.style.getPropertyValue('--mod-elang-media-ratio')).toBe('');

        fake(p.media(), {videoWidth: 720, videoHeight: 1280});
        p.media().dispatchEvent(new Event('loadedmetadata'));

        expect((stage.style as unknown as Record<string, string>).aspectRatio).toBe('720 / 1280');
        expect(stage.style.getPropertyValue('--mod-elang-media-ratio')).toBe(String(720 / 1280));
    });

    test('a medium whose metadata is already there is matched at once', async() => {
        jest.spyOn(HTMLMediaElement.prototype, 'readyState', 'get').mockReturnValue(1);
        jest.spyOn(HTMLVideoElement.prototype, 'videoWidth', 'get').mockReturnValue(1920);
        jest.spyOn(HTMLVideoElement.prototype, 'videoHeight', 'get').mockReturnValue(1080);
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay('overlaytop')}});

        const stage = region(p.player).firstElementChild as HTMLElement;
        expect(stage.style.getPropertyValue('--mod-elang-media-ratio')).toBe(String(1920 / 1080));
    });

    test('metadata without picture dimensions keeps the stylesheet\'s fallback ratio', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay('overlaytop')}});
        const stage = region(p.player).firstElementChild as HTMLElement;

        fake(p.media(), {videoWidth: 640, videoHeight: 0});
        p.media().dispatchEvent(new Event('loadedmetadata'));

        expect(stage.style.getPropertyValue('--mod-elang-media-ratio')).toBe('');
    });

    test('an audio track in an overlay position has no picture to match and no decoding warning', async() => {
        const media = {...VIDEOFILE, mimetype: 'audio/mpeg', files: [{url: 'https://moodle.test/a.mp3', filename: 'a.mp3',
            mimetype: 'audio/mpeg'}]};
        const p = await startPlayer({exercise: {media, playback: overlay('overlaytop')}});
        const stage = region(p.player).firstElementChild as HTMLElement;

        fake(p.media(), {readyState: 1});
        p.media().dispatchEvent(new Event('loadedmetadata'));

        expect(p.media().tagName).toBe('AUDIO');
        expect(stage.style.getPropertyValue('--mod-elang-media-ratio')).toBe('');
        expect(region(p.player).querySelector('.mod_elang-novideo')).toBeNull();
    });

    test('a provider embed in an overlay position keeps the fallback ratio', async() => {
        const media = {...NOMEDIA, kind: 'provider', provider: 'vimeo', providerref: '1', requiresconsent: false};
        const p = await startPlayer({exercise: {media, playback: overlay('overlaytop')}});

        const stage = region(p.player).firstElementChild as HTMLElement;
        expect(stage.querySelector('iframe')).not.toBeNull();
        expect(stage.style.getPropertyValue('--mod-elang-media-ratio')).toBe('');
    });

    describe('fullscreen', () => {
        let fullscreenElement: Element | null = null;
        const request = jest.fn((): Promise<void> => Promise.resolve());
        const exit = jest.fn((): Promise<void> => Promise.resolve());

        beforeEach(() => {
            fullscreenElement = null;
            request.mockClear();
            exit.mockClear();
            Object.defineProperty(HTMLElement.prototype, 'requestFullscreen', {value: request, configurable: true});
            Object.defineProperty(document, 'fullscreenElement', {get: () => fullscreenElement, configurable: true});
            Object.defineProperty(document, 'exitFullscreen', {value: exit, configurable: true});
        });

        afterEach(() => {
            delete (HTMLElement.prototype as unknown as Record<string, unknown>).requestFullscreen;
            delete (document as unknown as Record<string, unknown>).fullscreenElement;
            delete (document as unknown as Record<string, unknown>).exitFullscreen;
        });

        const enter = (element: Element | null): void => {
            fullscreenElement = element;
            document.dispatchEvent(new Event('fullscreenchange'));
        };

        test('the stage, not the bare medium, goes fullscreen from its own labelled toggle', async() => {
            const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay('overlaybottom')}});
            const stage = region(p.player).firstElementChild as HTMLElement;
            const button = stage.querySelector('[data-action="stagefullscreen"]') as HTMLButtonElement;

            expect(button.type).toBe('button');
            expect(button.getAttribute('aria-pressed')).toBe('false');
            expect(button.textContent).toBe(p.str.pack.player_fullscreen);
            expect(p.media().getAttribute('controlsList')).toBe('nofullscreen');

            button.click();
            expect(request).toHaveBeenCalledTimes(1);
            expect(request.mock.instances[0]).toBe(stage);

            enter(stage);
            expect(stage.classList.contains('mod_elang-stage-fullscreen-active')).toBe(true);
            expect(button.getAttribute('aria-pressed')).toBe('true');
            expect(button.textContent).toBe(p.str.pack.player_exitfullscreen);

            button.click();
            expect(exit).toHaveBeenCalledTimes(1);
            expect(request).toHaveBeenCalledTimes(1);

            enter(null);
            expect(stage.classList.contains('mod_elang-stage-fullscreen-active')).toBe(false);
            expect(button.getAttribute('aria-pressed')).toBe('false');
            expect(button.textContent).toBe(p.str.pack.player_fullscreen);
        });

        test('another element going fullscreen does not mark the stage', async() => {
            const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay('overlaybottom')}});
            const stage = region(p.player).firstElementChild as HTMLElement;

            enter(p.media());

            expect(stage.classList.contains('mod_elang-stage-fullscreen-active')).toBe(false);
        });

        test('a refused request or exit is logged, not shown', async() => {
            const refused = new TypeError('Permissions check failed');
            request.mockImplementationOnce(() => Promise.reject(refused));
            exit.mockImplementationOnce(() => Promise.reject(refused));
            const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay('overlaybottom')}});
            const stage = region(p.player).firstElementChild as HTMLElement;
            const button = stage.querySelector('[data-action="stagefullscreen"]') as HTMLButtonElement;

            button.click();
            await settle();
            enter(stage);
            button.click();
            await settle();

            expect(p.log.debug).toHaveBeenCalledTimes(2);
            expect(p.log.debug).toHaveBeenCalledWith(refused);
            expect(p.log.error).not.toHaveBeenCalled();
        });

        test('below the medium there is no stage and no extra control', async() => {
            const p = await startPlayer({exercise: {media: VIDEOFILE}});

            expect(p.player.querySelector('[data-action="stagefullscreen"]')).toBeNull();
            expect(p.media().hasAttribute('controlsList')).toBe(false);
        });
    });

    test('without the Fullscreen API the medium keeps its own button', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay('overlaybottom')}});

        expect(p.player.querySelector('[data-action="stagefullscreen"]')).toBeNull();
        expect(p.media().hasAttribute('controlsList')).toBe(false);
    });
});

describe('undecodable video track', () => {
    const warning = (player: HTMLElement): HTMLElement | null => region(player).querySelector('.mod_elang-novideo');

    test('metadata without a picture size warns once, above the medium, as an alert', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        fake(p.media(), {readyState: 1, videoWidth: 0, currentSrc: 'https://moodle.test/clip.avi'});

        p.media().dispatchEvent(new Event('loadedmetadata'));
        p.media().dispatchEvent(new Event('playing'));

        const notices = region(p.player).querySelectorAll('.mod_elang-novideo');
        expect(notices).toHaveLength(1);
        const notice = notices[0] as HTMLElement;
        expect(notice.getAttribute('role')).toBe('alert');
        expect(notice.textContent).toBe(p.str.pack.player_novideotrack);
        expect(notice.nextElementSibling).toBe(p.media());
    });

    test('a decoded picture does not warn', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        fake(p.media(), {readyState: 4, videoWidth: 1280});

        p.media().dispatchEvent(new Event('playing'));

        expect(warning(p.player)).toBeNull();
    });

    test.each(['https://moodle.test/a.mp3', 'https://moodle.test/a.M4A?token=1', 'https://moodle.test/a.opus#t=3'])(
        'an audio file in a video element (%s) is not a decoding problem', async(src) => {
            const p = await startPlayer({exercise: {media: VIDEOFILE}});
            fake(p.media(), {readyState: 1, videoWidth: 0, currentSrc: src});

            p.media().dispatchEvent(new Event('loadedmetadata'));

            expect(warning(p.player)).toBeNull();
        });

    test('before metadata nothing can be said yet', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        fake(p.media(), {readyState: 0, videoWidth: 0});

        p.media().dispatchEvent(new Event('playing'));

        expect(warning(p.player)).toBeNull();
    });

    test('an audio element is never checked', async() => {
        const media = {...VIDEOFILE, mimetype: 'audio/wav', files: [{url: 'https://moodle.test/a.wav', filename: 'a.wav',
            mimetype: 'audio/wav'}]};
        const p = await startPlayer({exercise: {media}});
        fake(p.media(), {readyState: 1});

        p.media().dispatchEvent(new Event('loadedmetadata'));

        expect(warning(p.player)).toBeNull();
    });
});

describe('height budget', () => {
    let frames: FrameRequestCallback[];

    beforeEach(() => {
        frames = [];
        jest.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => {
            frames.push(callback);
            return frames.length;
        });
        jest.spyOn(window, 'cancelAnimationFrame').mockImplementation(() => undefined);
    });

    afterEach(() => {
        delete (window as unknown as Record<string, unknown>).ResizeObserver;
    });

    const runFrames = (): void => {
        frames.splice(0).forEach((callback) => callback(0));
    };

    /**
     * Place the player and size its chrome; jsdom has no layout.
     *
     * @param player The player root
     * @param top Where the player begins in the viewport
     * @param visible Region name to rendered height, for the regions that are displayed
     */
    const layout = (player: HTMLElement, top: number, visible: Record<string, number>): void => {
        jest.spyOn(player, 'getBoundingClientRect').mockReturnValue({top} as DOMRect);
        Object.entries(visible).forEach(([name, height]) => {
            const element = player.querySelector('[data-region="' + name + '"]') as HTMLElement;
            fake(element, {offsetParent: document.body});
            jest.spyOn(element, 'getBoundingClientRect').mockReturnValue({height} as DOMRect);
        });
    };

    const property = (player: HTMLElement, name: string): string => player.style.getPropertyValue(name);

    test('below the medium the transcript is served first, down to its floor, the picture takes the rest', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        // 768 high window, player at 84, 16 reserve: 668. Status and controls
        // shown (68); the score line is not displayed and takes nothing.
        layout(p.player, 84, {status: 20, controls: 48});

        runFrames();

        expect(property(p.player, '--mod-elang-available-height')).toBe('668px');
        expect(property(p.player, '--mod-elang-transcript-height')).toBe('240px');
        expect(property(p.player, '--mod-elang-media-height')).toBe('360px');
    });

    test('on a short screen the transcript keeps its floor and the picture gives way', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        layout(p.player, 500, {status: 20, controls: 48});

        runFrames();

        expect(property(p.player, '--mod-elang-transcript-height')).toBe('140px');
        expect(property(p.player, '--mod-elang-media-height')).toBe('44px');
    });

    test('with less room than the floor the transcript takes all of it and the picture none', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        layout(p.player, 600, {status: 20, controls: 48});

        runFrames();

        expect(property(p.player, '--mod-elang-transcript-height')).toBe('84px');
        expect(property(p.player, '--mod-elang-media-height')).toBe('0px');
    });

    test('with the caption over the picture the stage gets everything but the chrome', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: overlay('overlaytop')}});
        layout(p.player, 84, {status: 20, controls: 48, score: 12});

        runFrames();

        expect(property(p.player, '--mod-elang-media-height')).toBe('588px');
        expect(property(p.player, '--mod-elang-transcript-height')).toBe('');
    });

    test('a player out of sight keeps the last published value instead of zero', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        layout(p.player, 84, {});
        runFrames();
        expect(property(p.player, '--mod-elang-available-height')).toBe('668px');

        layout(p.player, 900, {});
        window.dispatchEvent(new Event('resize'));
        runFrames();

        expect(property(p.player, '--mod-elang-available-height')).toBe('668px');
    });

    test('resize, rotation and fullscreen changes measure again, once per frame', async() => {
        const cancelled = new Set<number>();
        (window.cancelAnimationFrame as jest.Mock).mockImplementation((id: number) => cancelled.add(id));
        const pending = (): number => frames.filter((_, index) => !cancelled.has(index + 1)).length;
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        layout(p.player, 84, {});
        runFrames();

        layout(p.player, 368, {});
        window.dispatchEvent(new Event('resize'));
        // Every player on the page (earlier tests leave theirs listening)
        // holds at most one frame; further events replace it, not add to it.
        const perevent = pending();
        window.dispatchEvent(new Event('orientationchange'));
        document.dispatchEvent(new Event('fullscreenchange'));
        expect(pending()).toBe(perevent);

        frames.forEach((callback, index) => {
            if (!cancelled.has(index + 1)) {
                callback(0);
            }
        });
        expect(property(p.player, '--mod-elang-available-height')).toBe('384px');
    });

    test('a change of page height above the player is observed where ResizeObserver exists', async() => {
        const observed: Element[] = [];
        let notify: () => void = () => undefined;
        (window as unknown as Record<string, unknown>).ResizeObserver = class {
            constructor(callback: () => void) {
                notify = callback;
            }

            observe(target: Element): void {
                observed.push(target);
            }
        };
        const p = await startPlayer({exercise: {media: VIDEOFILE}});
        runFrames();
        layout(p.player, 284, {});

        notify();
        runFrames();

        expect(observed).toEqual([document.body, document.body]);
        expect(property(p.player, '--mod-elang-available-height')).toBe('468px');
    });
});
