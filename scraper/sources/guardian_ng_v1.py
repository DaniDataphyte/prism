"""Guardian Nigeria article-body selector for the shared PRISM collector."""


def build_collector(base, config):
    return base({**config, 'body_selectors': ['.gdn-article__body', 'article']})
