FROM likeshop/php:7.2.4-fpm

# 小程序云端编译需要在 PHP 运行环境内调用 Node（uni-app CLI + miniprogram-ci）
RUN curl -fsSL https://npmmirror.com/mirrors/node/v16.20.2/node-v16.20.2-linux-x64.tar.xz -o /tmp/node.tar.xz \
    && tar -xJf /tmp/node.tar.xz -C /usr/local \
    && ln -sf /usr/local/node-v16.20.2-linux-x64/bin/node /usr/local/bin/node \
    && ln -sf /usr/local/node-v16.20.2-linux-x64/bin/npm /usr/local/bin/npm \
    && ln -sf /usr/local/node-v16.20.2-linux-x64/bin/npx /usr/local/bin/npx \
    && rm -f /tmp/node.tar.xz \
    && node -v && npm -v
